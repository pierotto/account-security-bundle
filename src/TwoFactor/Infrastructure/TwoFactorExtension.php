<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\TwoFactor\Infrastructure;

use Pierotto\AccountSecurity\Shared\Application\Lock\NamedLock;
use Pierotto\AccountSecurity\TwoFactor\Application\BackupCode\BackupCodes;
use Pierotto\AccountSecurity\TwoFactor\Application\Limiter\TwoFactorAttempts;
use Pierotto\AccountSecurity\TwoFactor\Application\TwoFactorCodeVerifier;
use Pierotto\AccountSecurity\TwoFactor\Application\TwoFactorEnrolment;
use Pierotto\AccountSecurity\TwoFactor\Domain\AuthenticatorApp\AuthenticatorAppInterface;
use Pierotto\AccountSecurity\TwoFactor\Domain\BackupCode\BackupCodeHasherInterface;
use Pierotto\AccountSecurity\TwoFactor\Domain\BackupCode\HmacBackupCodeHasher;
use Pierotto\AccountSecurity\TwoFactor\Infrastructure\AuthenticatorApp\SchebAuthenticatorApp;
use Pierotto\SymfonyCore\Domain\Clock\ClockInterface;
use Scheb\TwoFactorBundle\Security\TwoFactor\Provider\Totp\TotpFactory;
use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * @phpstan-type TwoFactorConfig array{enabled: bool, issuer: string|null, leeway: int<0, 29>, limiter: string|null, backup_code_key: string|null, legacy_backup_code_hashers: list<string>}
 *
 * @internal
 */
final class TwoFactorExtension
{
    private const array PACKAGES = [
        'scheb/2fa-totp' => TotpFactory::class,
        'symfony/rate-limiter' => RateLimiterFactoryInterface::class,
    ];

    /**
     * @return ArrayNodeDefinition<TreeBuilder<'array'>>
     */
    public static function node(): ArrayNodeDefinition
    {
        $node = new TreeBuilder('two_factor')->getRootNode();
        $node
            ->canBeEnabled()
            ->validate()
                ->ifTrue(static fn (mixed $config): bool => \is_array($config) && true === $config['enabled']
                    && \in_array(null, [$config['issuer'], $config['limiter'], $config['backup_code_key']], true))
                ->thenInvalid('Two-factor authentication needs "issuer", "limiter" and "backup_code_key".')
            ->end()
            ->children()
                ->scalarNode('issuer')
                    ->info('Name of the site in the authenticator app, without a colon.')
                    ->example('Example')
                    ->defaultNull()
                    ->cannotBeEmpty()
                    ->validate()
                        ->ifTrue(static fn (mixed $issuer): bool => \is_string($issuer) && \str_contains($issuer, ':'))
                        ->thenInvalid('The issuer must not contain a colon, %s does.')
                    ->end()
                ->end()
                ->integerNode('leeway')
                    ->info('Seconds the clock of the phone may be ahead or behind. A code lasts 30 seconds.')
                    ->min(0)
                    ->max(29)
                    ->defaultValue(1)
                ->end()
                ->scalarNode('limiter')
                    ->info('Name of a limiter in framework.rate_limiter, shared by every place that asks for a code.')
                    ->example('two_factor_code')
                    ->defaultNull()
                    ->cannotBeEmpty()
                ->end()
                ->scalarNode('backup_code_key')
                    ->info('Secret of at least 32 random bytes. Backup codes stop working when it changes.')
                    ->example('%env(base64:BACKUP_CODE_KEY)%')
                    ->defaultNull()
                    ->cannotBeEmpty()
                ->end()
                ->arrayNode('legacy_backup_code_hashers')
                    ->info('Services that hash backup codes the way the application did before.')
                    ->scalarPrototype()->cannotBeEmpty()->end()
                ->end()
            ->end();

        return $node;
    }

    /**
     * @param TwoFactorConfig $config
     */
    public static function register(array $config, ContainerConfigurator $container): void
    {
        self::assertPackages();

        $container->services()
            ->set('account_security.totp_factory', TotpFactory::class)->args([null, $config['issuer'], [], service(ClockInterface::class)])
            ->set(SchebAuthenticatorApp::class)->args([service('account_security.totp_factory'), $config['leeway']])
            ->alias(AuthenticatorAppInterface::class, SchebAuthenticatorApp::class)
            ->set(HmacBackupCodeHasher::class)->args([$config['backup_code_key']])
            ->alias(BackupCodeHasherInterface::class, HmacBackupCodeHasher::class)
            ->set(BackupCodes::class)->args([
                service(BackupCodeHasherInterface::class),
                \array_map(service(...), $config['legacy_backup_code_hashers']),
            ])
            ->set(TwoFactorAttempts::class)->args([service('limiter.' . $config['limiter']), service(NamedLock::class), service('logger')])
            ->set(TwoFactorCodeVerifier::class)->autowire()
            ->set(TwoFactorEnrolment::class)->autowire();
    }

    private static function assertPackages(): void
    {
        $missing = \array_keys(\array_filter(
            self::PACKAGES,
            static fn (string $class): bool => !\class_exists($class) && !\interface_exists($class),
        ));

        if ([] !== $missing) {
            throw new InvalidConfigurationException(\sprintf('"account_security.two_factor" needs packages that are not installed. Run "composer require %s".', \implode(' ', $missing)));
        }
    }
}
