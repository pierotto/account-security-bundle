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

    public function testTwoFactorNeedsItsPackagesOnlyWhenItIsEnabled(): void
    {
        self::assertSame('booted', $this->bootWithoutPackages());
        self::assertSame(
            '"account_security.two_factor" needs packages that are not installed. Run "composer require scheb/2fa-totp symfony/rate-limiter".',
            $this->bootWithoutPackages('enabled'),
        );
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('invalidTwoFactorConfigurations')]
    public function testRefusesAnInvalidTwoFactorConfiguration(array $config, string $message): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage($message);

        $this->boot(['two_factor' => $config + TestKernel::TWO_FACTOR]);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidTwoFactorConfigurations(): iterable
    {
        yield 'no issuer' => [['issuer' => null], 'cannot contain an empty value'];
        yield 'an empty key' => [['backup_code_key' => ''], 'cannot contain an empty value'];
        yield 'a colon in the issuer' => [['issuer' => 'A:B'], 'must not contain a colon'];
        yield 'a leeway as long as the code' => [['leeway' => 30], 'Should be less than or equal to 29'];
        yield 'a negative leeway' => [['leeway' => -1], 'Should be greater than or equal to 0'];
    }

    public function testRefusesTwoFactorWithoutTheRequiredOptions(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('Two-factor authentication needs "issuer", "limiter" and "backup_code_key".');

        $this->boot(['two_factor' => ['issuer' => 'Example']]);
    }

    private function bootWithoutPackages(string $argument = ''): string
    {
        $process = \proc_open([\PHP_BINARY, __DIR__ . '/Fixture/boot_without_two_factor_packages.php', $argument], [1 => ['pipe', 'w']], $pipes);
        \assert(\is_resource($process) && \is_resource($pipes[1]));
        $output = (string) \stream_get_contents($pipes[1]);
        \proc_close($process);

        return $output;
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
