<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Passkey\Infrastructure;

use Doctrine\ORM\EntityManagerInterface;
use Pierotto\AccountSecurity\Passkey\Application\Challenge\PasskeyChallenges;
use Pierotto\AccountSecurity\Passkey\Application\Confirmation\Confirmations;
use Pierotto\AccountSecurity\Passkey\Application\Factory\PasskeyFactory;
use Pierotto\AccountSecurity\Passkey\Application\Link\PasskeySetupLinks;
use Pierotto\AccountSecurity\Passkey\Application\Resolver\PasskeyAccountResolver;
use Pierotto\AccountSecurity\Passkey\Application\Resolver\PasskeyNamesResolver;
use Pierotto\AccountSecurity\Passkey\Application\Resolver\PasskeySetupAccountResolver;
use Pierotto\AccountSecurity\Passkey\Application\Transaction\PasskeyTransaction;
use Pierotto\AccountSecurity\Passkey\Application\Transaction\PasskeyUseTransaction;
use Pierotto\AccountSecurity\Passkey\Application\UseCase\CompletePasskeySetupUseCase;
use Pierotto\AccountSecurity\Passkey\Application\UseCase\ConfirmWithPasskeyUseCase;
use Pierotto\AccountSecurity\Passkey\Application\UseCase\IssuePasskeySetupLinkUseCase;
use Pierotto\AccountSecurity\Passkey\Application\UseCase\RegisterPasskeyUseCase;
use Pierotto\AccountSecurity\Passkey\Application\UseCase\RemoveAllPasskeysUseCase;
use Pierotto\AccountSecurity\Passkey\Application\UseCase\RemovePasskeyUseCase;
use Pierotto\AccountSecurity\Passkey\Application\UseCase\RenamePasskeyUseCase;
use Pierotto\AccountSecurity\Passkey\Application\UseCase\ResetPasskeysUseCase;
use Pierotto\AccountSecurity\Passkey\Application\UseCase\RevokePasskeySetupLinksUseCase;
use Pierotto\AccountSecurity\Passkey\Application\UseCase\SignInWithPasskeyUseCase;
use Pierotto\AccountSecurity\Passkey\Application\UseCase\StartPasskeyConfirmationUseCase;
use Pierotto\AccountSecurity\Passkey\Application\UseCase\StartPasskeyRegistrationUseCase;
use Pierotto\AccountSecurity\Passkey\Application\UseCase\StartPasskeySetupUseCase;
use Pierotto\AccountSecurity\Passkey\Application\UseCase\StartPasskeySignInUseCase;
use Pierotto\AccountSecurity\Passkey\Domain\Ceremony\PasskeyCeremonyInterface;
use Pierotto\AccountSecurity\Passkey\Domain\Provider\PasskeyAccountProviderInterface;
use Pierotto\AccountSecurity\Passkey\Domain\Repository\PasskeyRepositoryInterface;
use Pierotto\AccountSecurity\Passkey\Domain\Store\PasskeyTicketStoreInterface;
use Pierotto\AccountSecurity\Passkey\Domain\Store\SetupLinkGenerationStoreInterface;
use Pierotto\AccountSecurity\Passkey\Infrastructure\Cache\PasskeyTicketStore;
use Pierotto\AccountSecurity\Passkey\Infrastructure\Cache\SetupLinkGenerationStore;
use Pierotto\AccountSecurity\Passkey\Infrastructure\Command\ResetPasskeysCommand;
use Pierotto\AccountSecurity\Passkey\Infrastructure\Orm\Repository\PasskeyRepository;
use Pierotto\AccountSecurity\Passkey\Infrastructure\WebAuthn\PasskeyCeremony;
use Pierotto\AccountSecurity\Shared\Application\Lock\NamedLock;
use Pierotto\SymfonyCore\Domain\Transaction\TransactionInterface;
use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator;

/**
 * @phpstan-type PasskeyConfig array{enabled: bool, origin: string|null, rp_id: string|null, ticket_cache: string|null, setup_link_ttl: positive-int, setup_url: string|null}
 *
 * @internal
 */
final class PasskeyExtension
{
    private const string PROVIDER_TAG = 'account_security.passkey_account_provider';

    private const int SECONDS_PER_DAY = 86400;

    /**
     * @return ArrayNodeDefinition<TreeBuilder<'array'>>
     */
    public static function node(): ArrayNodeDefinition
    {
        $node = new TreeBuilder('passkey')->getRootNode();
        $node
            ->canBeEnabled()
            ->validate()
                ->ifTrue(static fn (mixed $config): bool => \is_array($config) && true === $config['enabled'] && (null === $config['origin'] || null === $config['ticket_cache']))
                ->thenInvalid('Passkeys need both "origin" and "ticket_cache".')
            ->end()
            ->children()
                ->scalarNode('origin')
                    ->info('Address of the site the browser answers from.')
                    ->example('https://www.example.com')
                    ->defaultNull()
                ->end()
                ->scalarNode('rp_id')
                    ->info('Domain every passkey is bound to for good. Null is the host of the origin without "www".')
                    ->example('example.com')
                    ->defaultNull()
                ->end()
                ->scalarNode('ticket_cache')
                    ->info('Service id of a cache pool shared by all servers and not cleared by a deploy.')
                    ->example('passkey.ticket.cache')
                    ->defaultNull()
                ->end()
                ->integerNode('setup_link_ttl')
                    ->info('Seconds a setup link works.')
                    ->min(1)
                    ->defaultValue(self::SECONDS_PER_DAY)
                ->end()
                ->scalarNode('setup_url')
                    ->info('Address of the setup page with {link} in it. Adds the command account-security:passkey:reset.')
                    ->example('https://www.example.com/passkey-setup#{link}')
                    ->defaultNull()
                ->end()
            ->end();

        return $node;
    }

    /**
     * @param PasskeyConfig $config
     */
    public static function register(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        \assert(null !== $config['ticket_cache']);

        $builder->registerForAutoconfiguration(PasskeyAccountProviderInterface::class)->addTag(self::PROVIDER_TAG);

        $services = $container->services();
        $services
            ->set(PasskeyCeremony::class)->args([$config['origin'], $config['rp_id'], service(PasskeyNamesResolver::class)])
            ->alias(PasskeyCeremonyInterface::class, PasskeyCeremony::class)
            ->set(PasskeyRepository::class)->args([service('doctrine')])->tag('doctrine.repository_service')
            ->alias(PasskeyRepositoryInterface::class, PasskeyRepository::class)
            ->set(PasskeyTicketStore::class)->args([service($config['ticket_cache']), service(NamedLock::class)])
            ->alias(PasskeyTicketStoreInterface::class, PasskeyTicketStore::class)
            ->set(SetupLinkGenerationStore::class)->args([service($config['ticket_cache']), service(NamedLock::class)])
            ->alias(SetupLinkGenerationStoreInterface::class, SetupLinkGenerationStore::class)
            ->set(PasskeyAccountResolver::class)->args([tagged_iterator(self::PROVIDER_TAG)])
            ->set(PasskeyNamesResolver::class)->args([service(PasskeyAccountResolver::class)])
            ->set(PasskeySetupLinks::class)->args([
                service(PasskeyTicketStoreInterface::class),
                service(SetupLinkGenerationStoreInterface::class),
                $config['setup_link_ttl'],
            ])
            ->set(PasskeyTransaction::class)->args([
                service(TransactionInterface::class),
                service(EntityManagerInterface::class),
                service('doctrine'),
                service(NamedLock::class),
            ]);

        foreach (self::autowired() as $class) {
            $services->set($class)->autowire();
        }

        if (null !== $config['setup_url']) {
            $services->set(ResetPasskeysCommand::class)
                ->args([service(PasskeyAccountResolver::class), service(ResetPasskeysUseCase::class), $config['setup_url']])
                ->tag('console.command');
        }
    }

    /**
     * @return list<class-string>
     */
    private static function autowired(): array
    {
        return [
            PasskeyChallenges::class,
            Confirmations::class,
            PasskeyFactory::class,
            PasskeySetupAccountResolver::class,
            PasskeyUseTransaction::class,
            CompletePasskeySetupUseCase::class,
            ConfirmWithPasskeyUseCase::class,
            IssuePasskeySetupLinkUseCase::class,
            RegisterPasskeyUseCase::class,
            RemoveAllPasskeysUseCase::class,
            RemovePasskeyUseCase::class,
            RenamePasskeyUseCase::class,
            ResetPasskeysUseCase::class,
            RevokePasskeySetupLinksUseCase::class,
            SignInWithPasskeyUseCase::class,
            StartPasskeyConfirmationUseCase::class,
            StartPasskeyRegistrationUseCase::class,
            StartPasskeySetupUseCase::class,
            StartPasskeySignInUseCase::class,
        ];
    }
}
