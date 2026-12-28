<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Tests;

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Pierotto\AccountSecurity\AccountSecurityBundle;
use Pierotto\AccountSecurity\Tests\Double\AdministratorProvider;
use Pierotto\AccountSecurity\Tests\Double\LegacyBackupCodeHasher;
use Pierotto\AccountSecurity\Tests\Double\MemberProvider;
use Pierotto\AccountSecurity\Tests\Double\PausingBackupCodeHasher;
use Pierotto\AccountSecurity\Tests\Double\Sha256BackupCodeHasher;
use Pierotto\AccountSecurity\Tests\Double\UnreliableCache;
use Pierotto\SymfonyCore\SymfonyCoreBundle;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

class TestKernel extends Kernel implements CompilerPassInterface
{
    use MicroKernelTrait;

    public const array PASSKEY = [
        'origin' => 'https://www.example.com',
        'ticket_cache' => 'test.ticket_cache',
        'setup_url' => 'https://www.example.com/setup#{link}',
    ];

    public const array TWO_FACTOR = [
        'issuer' => 'Example',
        'limiter' => 'two_factor_code',
        'backup_code_key' => 'key of the tests, which has more than 32 bytes',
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
        return \sys_get_temp_dir() . '/account-security-bundle/' . \hash('xxh128', \serialize([static::class, $this->config, $this->databaseUrl, $this->isTicketCacheShared]));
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
        if (isset($this->config['two_factor']) && \interface_exists(RateLimiterFactoryInterface::class)) {
            $container->extension('framework', ['rate_limiter' => ['two_factor_code' => [
                'policy' => 'sliding_window',
                'limit' => 5,
                'interval' => '15 minutes',
                'cache_pool' => 'test.shared_cache',
                // The package must not rely on the lock of the limiter.
                'lock_factory' => null,
            ]]]);
        }
        $container->extension('doctrine', [
            'dbal' => ['url' => $this->databaseUrl],
            'orm' => ['mappings' => ['Entity' => [
                'type' => 'attribute',
                'is_bundle' => false,
                'dir' => __DIR__ . '/Entity',
                'prefix' => __NAMESPACE__ . '\\Entity',
            ]]],
        ]);
        $container->extension('account_security', $this->config);

        $services = $container->services();
        $services->set('logger', NullLogger::class);
        $services->set(UnreliableCache::class);
        $services->alias('test.ticket_cache', $this->isTicketCacheShared ? 'test.shared_cache' : UnreliableCache::class)->public();
        $services->set(MemberProvider::class)->autowire()->autoconfigure()->public();
        $services->set(LegacyBackupCodeHasher::class);
        $services->set(Sha256BackupCodeHasher::class);
        $services->set(PausingBackupCodeHasher::class)->public();
        $services->set(AdministratorProvider::class)->autoconfigure()->public();
    }
}
