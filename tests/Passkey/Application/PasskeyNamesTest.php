<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Tests\Passkey\Application;

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\LockWaitTimeoutException;
use Doctrine\DBAL\Tools\DsnParser;
use Pierotto\AccountSecurity\Passkey\Application\UseCase\IssuePasskeySetupLinkUseCase;
use Pierotto\AccountSecurity\Passkey\Application\UseCase\StartPasskeyRegistrationUseCase;
use Pierotto\AccountSecurity\Passkey\Application\UseCase\StartPasskeySetupUseCase;
use Pierotto\AccountSecurity\Passkey\Domain\Model\PasskeyAccountInterface;
use Pierotto\AccountSecurity\Shared\Domain\ValueObject\AccountId;
use Pierotto\AccountSecurity\Tests\Double\Administrator;
use Pierotto\AccountSecurity\Tests\NamesKernel;
use Pierotto\AccountSecurity\Tests\PasskeyTestCase;
use Pierotto\AccountSecurity\Tests\TestKernel;

final class PasskeyNamesTest extends PasskeyTestCase
{
    protected function createKernel(): TestKernel
    {
        return new NamesKernel(databaseUrl: self::getDatabaseUrl());
    }

    public function testTheServiceNamesAnAccountInTheDatabase(): void
    {
        $this->assertNames('member1@example.com (Example: administrace)', 'Member 1, administrace', $this->createMember());
    }

    public function testTheServiceNamesAnAccountOutsideTheDatabase(): void
    {
        $this->assertNames('1 (Example: administration)', 'Administrator, administration', new Administrator('1'));
    }

    public function testAnAccountOfAGroupWithoutAProviderNamesItself(): void
    {
        $account = self::createStub(PasskeyAccountInterface::class);
        $account->method('getAccountId')->willReturn(new AccountId('other', '1'));
        $account->method('getPasskeyUserName')->willReturn('jane@example.com');
        $account->method('getPasskeyDisplayName')->willReturn('Jane');

        $options = $this->get(StartPasskeyRegistrationUseCase::class)->execute($account)->options;

        self::assertUserNames('jane@example.com', 'Jane', $options);
    }

    public function testTheRowOfANamedAccountIsLocked(): void
    {
        $member = $this->createMember();
        $other = DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql'])->parse(self::getDatabaseUrl()));
        $lock = static fn (): mixed => $other->fetchOne('SELECT id FROM member WHERE id = 1 FOR UPDATE NOWAIT');
        $refusal = null;
        $this->getProvider()->beforeReturn = static function () use ($lock, &$refusal): void {
            $refusal = self::catch(LockWaitTimeoutException::class, $lock);
        };

        $this->register($member);

        self::assertInstanceOf(LockWaitTimeoutException::class, $refusal);
        self::assertSame(1, $lock());
        self::assertSame(['Phone'], $this->findNames($member));
    }

    private function assertNames(string $userName, string $displayName, PasskeyAccountInterface $account): void
    {
        $registration = $this->get(StartPasskeyRegistrationUseCase::class)->execute($account)->options;
        $link = $this->get(IssuePasskeySetupLinkUseCase::class)->execute($account)->link;
        $setup = $this->get(StartPasskeySetupUseCase::class)->execute($link, $account->getAccountId()->group)->options;

        self::assertUserNames($userName, $displayName, $registration);
        self::assertUserNames($userName, $displayName, $setup);
    }
}
