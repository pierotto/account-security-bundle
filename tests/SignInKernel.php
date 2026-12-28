<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Tests;

use Doctrine\Bundle\MigrationsBundle\DoctrineMigrationsBundle;
use Pierotto\AccountSecurity\Tests\Double\CodeTwoFactorProvider;
use Pierotto\AccountSecurity\Tests\Double\ConvertBackupCodes;
use Pierotto\AccountSecurity\Tests\Double\PasskeyLikeAuthenticator;
use Pierotto\AccountSecurity\Tests\Entity\TwoFactorMember;
use Scheb\TwoFactorBundle\SchebTwoFactorBundle;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\Config\Resource\FileResource;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\Component\Yaml\Yaml;

/**
 * An application set up as README.md advises, with its configuration of scheb, the firewall and migrations.
 */
final class SignInKernel extends TestKernel
{
    public function registerBundles(): iterable
    {
        return [...parent::registerBundles(), new SecurityBundle(), new TwigBundle(), new SchebTwoFactorBundle(), new DoctrineMigrationsBundle()];
    }

    public function answer(): Response
    {
        return new Response('inside');
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        parent::configureContainer($container);

        $container->extension('framework', ['session' => ['storage_factory_id' => 'session.storage.factory.mock_file']]);
        foreach (['scheb_two_factor', 'security', 'doctrine_migrations'] as $extension) {
            $container->extension($extension, self::readConfiguration($extension));
        }
        $container->extension('security', [
            'password_hashers' => [TwoFactorMember::class => 'plaintext'],
            'providers' => ['members' => ['entity' => ['class' => TwoFactorMember::class, 'property' => 'email']]],
            'firewalls' => ['main' => ['json_login' => ['check_path' => '/login'], 'logout' => ['path' => '/logout'], 'custom_authenticators' => [PasskeyLikeAuthenticator::class]]],
            'access_control' => [
                ['path' => '^/2fa', 'roles' => 'IS_AUTHENTICATED_2FA_IN_PROGRESS'],
                ['path' => '^/private', 'roles' => 'ROLE_USER'],
            ],
        ]);

        $container->services()->set(PasskeyLikeAuthenticator::class);
        $container->services()->set(CodeTwoFactorProvider::class)->autowire()->autoconfigure();
        $container->services()->set(ConvertBackupCodes::class)->autowire()->autoconfigure();
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        foreach (['login', 'passkey', '2fa', 'private'] as $path) {
            $routes->add($path, '/' . $path)->controller('kernel::answer');
        }
    }

    protected function build(ContainerBuilder $container): void
    {
        parent::build($container);

        $container->addResource(new FileResource(\dirname(__DIR__) . '/README.md'));
    }

    /**
     * @return array<string, mixed>
     */
    private static function readConfiguration(string $extension): array
    {
        \preg_match_all('/^```yaml\n(.+?)^```$/ms', (string) \file_get_contents(\dirname(__DIR__) . '/README.md'), $matches);
        foreach ($matches[1] as $block) {
            $config = Yaml::parse($block);
            if (\is_array($config) && \is_array($config[$extension] ?? null)) {
                /** @var array<string, mixed> */
                return $config[$extension];
            }
        }

        throw new \LogicException(\sprintf('README.md does not configure "%s".', $extension));
    }
}
