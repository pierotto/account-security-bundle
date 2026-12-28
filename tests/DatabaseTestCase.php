<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Tests;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * On MariaDB, whose collations and row locks the package relies on. Skipped without TEST_MARIADB_HOST.
 */
abstract class DatabaseTestCase extends TestCase
{
    use ClockSensitiveTrait;

    protected TestKernel $kernel;

    protected function setUp(): void
    {
        $this->kernel = $this->createKernel();
        $this->kernel->boot();
        $this->createSchema();
    }

    protected function tearDown(): void
    {
        if (isset($this->kernel)) {
            $this->kernel->shutdown();
        }
    }

    protected function createKernel(): TestKernel
    {
        return new TestKernel(databaseUrl: self::getDatabaseUrl());
    }

    protected static function getDatabaseUrl(): string
    {
        $host = \getenv('TEST_MARIADB_HOST');
        if (!\is_string($host) || '' === $host) {
            self::markTestSkipped('TEST_MARIADB_HOST is not set.');
        }

        return \sprintf('mysql://root:test@%s:3306/test?serverVersion=11.8.0-MariaDB&charset=utf8mb4', $host);
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    protected function get(string $class): object
    {
        $container = $this->kernel->getContainer()->get('test.service_container');
        \assert($container instanceof ContainerInterface);
        $service = $container->get($class);
        \assert($service instanceof $class);

        return $service;
    }

    /**
     * @template T of \Throwable
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    protected static function catch(string $class, \Closure $step): \Throwable
    {
        try {
            $step();
        } catch (\Throwable $exception) {
            self::assertInstanceOf($class, $exception);

            return $exception;
        }

        self::fail(\sprintf('%s was not thrown.', $class));
    }

    private function createSchema(): void
    {
        $entityManager = $this->get(EntityManagerInterface::class);
        $schemaTool = new SchemaTool($entityManager);
        $metadata = $entityManager->getMetadataFactory()->getAllMetadata();
        $schemaTool->dropSchema($metadata);
        $schemaTool->createSchema($metadata);
    }
}
