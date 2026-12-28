<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Tests;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Pierotto\AccountSecurity\Passkey\Application\UseCase\StartPasskeySignInUseCase;
use Pierotto\AccountSecurity\Passkey\Infrastructure\Command\ResetPasskeysCommand;
use Pierotto\AccountSecurity\Passkey\Infrastructure\Orm\Entity\Passkey;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerInterface;

final class AccountSecurityBundleTest extends TestCase
{
    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('switches')]
    public function testTheEntityAndTheServicesExistOnlyWithPasskeysEnabled(array $config, bool $isEnabled): void
    {
        $container = $this->boot($config);

        $entityManager = $container->get(EntityManagerInterface::class);
        \assert($entityManager instanceof EntityManagerInterface);
        $entities = \array_column($entityManager->getMetadataFactory()->getAllMetadata(), 'name');

        self::assertSame($isEnabled, \in_array(Passkey::class, $entities, true));
        self::assertSame($isEnabled, $container->has(StartPasskeySignInUseCase::class));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, bool}>
     */
    public static function switches(): iterable
    {
        yield 'no configuration' => [[], false];
        yield 'disabled' => [['passkey' => ['enabled' => false] + TestKernel::PASSKEY], false];
        yield 'enabled' => [['passkey' => TestKernel::PASSKEY], true];
    }

    public function testTheCommandExistsOnlyWithTheAddressOfTheSetupPage(): void
    {
        self::assertTrue($this->boot(['passkey' => TestKernel::PASSKEY])->has(ResetPasskeysCommand::class));
        self::assertFalse($this->boot(['passkey' => ['setup_url' => null] + TestKernel::PASSKEY])->has(ResetPasskeysCommand::class));
    }

    #[DataProvider('incompleteConfigurations')]
    public function testRefusesAnIncompleteConfiguration(string $missing): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('Passkeys need both "origin" and "ticket_cache".');

        $this->boot(['passkey' => [$missing => null] + TestKernel::PASSKEY]);
    }

    /**
     * @return iterable<array{string}>
     */
    public static function incompleteConfigurations(): iterable
    {
        yield ['origin'];
        yield ['ticket_cache'];
    }

    /**
     * @param array<string, mixed> $config
     */
    private function boot(array $config): ContainerInterface
    {
        $kernel = new TestKernel($config);
        $kernel->boot();
        $container = $kernel->getContainer()->get('test.service_container');
        \assert($container instanceof ContainerInterface);

        return $container;
    }
}
