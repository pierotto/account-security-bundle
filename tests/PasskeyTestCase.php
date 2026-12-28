<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Tests;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\TestCase;
use Pierotto\AccountSecurity\Passkey\Application\Dto\NewPasskey;
use Pierotto\AccountSecurity\Passkey\Application\Dto\PasskeyAnswer;
use Pierotto\AccountSecurity\Passkey\Application\UseCase\ConfirmWithPasskeyUseCase;
use Pierotto\AccountSecurity\Passkey\Application\UseCase\RegisterPasskeyUseCase;
use Pierotto\AccountSecurity\Passkey\Application\UseCase\StartPasskeyConfirmationUseCase;
use Pierotto\AccountSecurity\Passkey\Application\UseCase\StartPasskeyRegistrationUseCase;
use Pierotto\AccountSecurity\Passkey\Domain\Model\PasskeyAccountInterface;
use Pierotto\AccountSecurity\Passkey\Domain\Model\PasskeyInterface;
use Pierotto\AccountSecurity\Passkey\Domain\Repository\PasskeyRepositoryInterface;
use Pierotto\AccountSecurity\Tests\Double\Member;
use Pierotto\AccountSecurity\Tests\Double\MemberProvider;
use Pierotto\AccountSecurity\Tests\Double\SoftwareAuthenticator;
use Pierotto\AccountSecurity\Tests\Double\UnreliableCache;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * On MariaDB, whose collations and row locks the package relies on. Skipped without TEST_MARIADB_HOST.
 */
abstract class PasskeyTestCase extends TestCase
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

    protected function createMember(int $id = 1, bool $hasPassword = false): Member
    {
        $member = new Member($id);
        $member->hasPassword = $hasPassword;
        $entityManager = $this->get(EntityManagerInterface::class);
        $entityManager->persist($member);
        $entityManager->flush();

        return $member;
    }

    protected function createDevice(): SoftwareAuthenticator
    {
        return new SoftwareAuthenticator('https://www.example.com', 'example.com');
    }

    protected function register(PasskeyAccountInterface $account, ?SoftwareAuthenticator $device = null, string $name = 'Phone'): PasskeyInterface
    {
        $device ??= $this->createDevice();
        $options = $this->get(StartPasskeyRegistrationUseCase::class)->execute($account);

        return $this->get(RegisterPasskeyUseCase::class)->execute(
            $account,
            new NewPasskey($options->ticket, $device->register($options->options), $name),
        );
    }

    protected function confirm(PasskeyAccountInterface $account, SoftwareAuthenticator $device): string
    {
        $options = $this->get(StartPasskeyConfirmationUseCase::class)->execute($account);

        return $this->get(ConfirmWithPasskeyUseCase::class)->execute($account, new PasskeyAnswer($options->ticket, $device->sign($options->options)));
    }

    /**
     * What is really saved, not what the entity manager remembers.
     *
     * @return list<string> names
     */
    protected function findNames(PasskeyAccountInterface $account): array
    {
        $this->get(EntityManagerInterface::class)->clear();

        return \array_map(
            static fn (PasskeyInterface $passkey): string => $passkey->getName(),
            $this->get(PasskeyRepositoryInterface::class)->findAllOf($account->getAccountId()),
        );
    }

    protected function findMember(int $id = 1): Member
    {
        $entityManager = $this->get(EntityManagerInterface::class);
        $entityManager->clear();
        $member = $entityManager->find(Member::class, $id);
        \assert($member instanceof Member);

        return $member;
    }

    protected function getProvider(): MemberProvider
    {
        return $this->get(MemberProvider::class);
    }

    protected function getCache(): UnreliableCache
    {
        return $this->get(UnreliableCache::class);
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
