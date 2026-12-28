<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity;

use Doctrine\Bundle\DoctrineBundle\DependencyInjection\Compiler\DoctrineOrmMappingsPass;
use Pierotto\AccountSecurity\Passkey\Infrastructure\PasskeyExtension;
use Pierotto\AccountSecurity\Shared\Application\Lock\NamedLock;
use Pierotto\AccountSecurity\TwoFactor\Infrastructure\TwoFactorExtension;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

/**
 * @phpstan-import-type PasskeyConfig from PasskeyExtension
 * @phpstan-import-type TwoFactorConfig from TwoFactorExtension
 */
final class AccountSecurityBundle extends AbstractBundle
{
    private const string PASSKEY_ENABLED_PARAMETER = 'account_security.passkey.enabled';

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->append(PasskeyExtension::node())
                ->append(TwoFactorExtension::node())
            ->end();
    }

    public function build(ContainerBuilder $container): void
    {
        $container->addCompilerPass(DoctrineOrmMappingsPass::createAttributeMappingDriver(
            ['Pierotto\AccountSecurity\Passkey\Infrastructure\Orm\Entity'],
            [__DIR__ . '/Passkey/Infrastructure/Orm/Entity'],
            enabledParameter: self::PASSKEY_ENABLED_PARAMETER,
        ));
    }

    /**
     * @param array<mixed> $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var array{passkey: PasskeyConfig, two_factor: TwoFactorConfig} $config */
        if ($config['passkey']['enabled'] || $config['two_factor']['enabled']) {
            $container->services()->set(NamedLock::class)->args([service('lock.factory')]);
        }

        if ($config['passkey']['enabled']) {
            // The pass above looks only whether the parameter exists.
            $container->parameters()->set(self::PASSKEY_ENABLED_PARAMETER, true);
            PasskeyExtension::register($config['passkey'], $container, $builder);
        }

        if ($config['two_factor']['enabled']) {
            TwoFactorExtension::register($config['two_factor'], $container);
        }
    }
}
