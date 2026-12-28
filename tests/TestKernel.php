<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Tests;

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Pierotto\AccountSecurity\AccountSecurityBundle;
use Pierotto\AccountSecurity\Tests\Double\AdministratorProvider;
use Pierotto\AccountSecurity\Tests\Double\MemberProvider;
use Pierotto\AccountSecurity\Tests\Double\UnreliableCache;
use Pierotto\SymfonyCore\SymfonyCoreBundle;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;

final class TestKernel extends Kernel implements CompilerPassInterface
{
    use MicroKernelTrait;

    public const array PASSKEY = [
        'origin' => 'https://www.example.com',
        'ticket_cache' => 'test.ticket_cache',
        'setup_url' => 'https://www.example.com/setup#{link}',
    ];

    /**
     * @param array<string, mixed> $config of the bundle
     */
    public function __construct(
        private readonly array $config = ['passkey' => self::PASSKEY],
        private readonly string $databaseUrl = 'mysql://nobody@localhost/none?serverVersion=11.8.0-MariaDB',
        private readonly bool $isTicketCacheShared = false,
    ) {
        parent::__construct('test', true);
    }

    public function registerBundles(): iterable
    {
        return [new FrameworkBundle(), new DoctrineBundle(), new SymfonyCoreBundle(), new AccountSecurityBundle()];
    }

    public function getProjectDir(): string
    {
        return \dirname(__DIR__);
    }

    public function getCacheDir(): string
    {
        return parent::getCacheDir() . '/' . \hash('xxh128', \serialize([$this->config, $this->databaseUrl, $this->isTicketCacheShared]));
    }

    /**
     * The container drops private services nobody in the kernel uses.
     */
    public function process(ContainerBuilder $container): void
    {
        foreach ([...$container->getDefinitions(), ...$container->getAliases()] as $id => $service) {
            if (\str_starts_with($id, 'Pierotto\\') || \str_starts_with($id, 'Doctrine\\')) {
                $service->setPublic(true);
            }
        }
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'test' => true,
            'secret' => 'test',
            'http_method_override' => false,
            'lock' => 'flock',
            'cache' => ['pools' => ['test.shared_cache' => ['adapter' => 'cache.adapter.filesystem']]],
        ]);
        $container->extension('doctrine', [
            'dbal' => ['url' => $this->databaseUrl],
            'orm' => ['mappings' => ['Double' => [
                'type' => 'attribute',
                'is_bundle' => false,
                'dir' => __DIR__ . '/Double',
                'prefix' => __NAMESPACE__ . '\\Double',
            ]]],
        ]);
        $container->extension('account_security', $this->config);

        $services = $container->services();
        $services->set('logger', NullLogger::class);
        $services->set(UnreliableCache::class);
        $services->alias('test.ticket_cache', $this->isTicketCacheShared ? 'test.shared_cache' : UnreliableCache::class)->public();
        $services->set(MemberProvider::class)->autowire()->autoconfigure()->public();
        $services->set(AdministratorProvider::class)->autoconfigure()->public();
    }
}
