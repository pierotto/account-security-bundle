<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Tests\TwoFactor;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Pierotto\AccountSecurity\Shared\Domain\Exception\DetachedAccountException;
use Pierotto\AccountSecurity\Tests\Entity\TwoFactorMember;
use Pierotto\AccountSecurity\Tests\TwoFactorTestCase;
use Pierotto\AccountSecurity\TwoFactor\Application\TwoFactorCodeVerifier;
use Pierotto\AccountSecurity\TwoFactor\Application\TwoFactorEnrolment;
use Pierotto\AccountSecurity\TwoFactor\Domain\Exception\InvalidTwoFactorCodeException;
use Pierotto\AccountSecurity\TwoFactor\Domain\Exception\InvalidTwoFactorSecretException;
use Pierotto\AccountSecurity\TwoFactor\Domain\Exception\OpenTransactionException;
use Pierotto\AccountSecurity\TwoFactor\Domain\Exception\TooManyTwoFactorAttemptsException;
use Pierotto\AccountSecurity\TwoFactor\Domain\Exception\TwoFactorCodeAlreadyUsedException;
use Pierotto\AccountSecurity\TwoFactor\Domain\ValueObject\TwoFactorState;
use Pierotto\SymfonyCore\Domain\Transaction\TransactionInterface;

#[Group('two-factor')]
final class TwoFactorCodeVerifierTest extends TwoFactorTestCase
{
    public function testACodeOfTheAppWorksOnceAndEndsTheEarlierOnes(): void
    {
        $member = $this->createMember();
        self::mockTime('2027-03-01 08:00:00');
        $earlier = self::codeAt('2027-03-01 07:59:59');
        $code = self::codeAt('2027-03-01 08:00:00');

        $this->verify($member, $code);

        self::assertSame(\intdiv(new \DateTimeImmutable('2027-03-01 08:00:00')->getTimestamp(), 30), $this->findState($member)?->lastTimeStep);
        $member = $this->reload($member);
        // The earlier code is still in time, but whoever sees a code sees the one before it too.
        foreach ([$code, \substr($code, 0, 3) . ' ' . \substr($code, 3), $earlier] as $used) {
            self::catch(TwoFactorCodeAlreadyUsedException::class, fn () => $this->verify($member, $used));
        }

        self::mockTime('2027-03-01 08:00:30');
        $this->verify($member, self::codeAt('2027-03-01 08:00:30'));
    }

    public function testTheTimeIsTheOneOfTheApplication(): void
    {
        $member = $this->createMember();
        self::mockTime('2040-01-01 00:00:00');

        self::catch(InvalidTwoFactorCodeException::class, fn () => $this->verify($member, self::codeAt('now')));
        $this->verify($member, self::codeAt('2040-01-01 00:00:00'));
    }

    public function testABackupCodeWorksOnceAndLeavesTheOthers(): void
    {
        $member = $this->createMember(['abcde23456', 'fghjk23456']);

        $this->verify($member, 'ABCDE-23456');

        self::assertCount(1, $this->findState($member)->backupCodeHashes ?? []);
        $member = $this->reload($member);
        self::catch(InvalidTwoFactorCodeException::class, fn () => $this->verify($member, 'abcde23456'));
        $this->verify($member, 'fghjk23456');
        self::assertSame([], $this->findState($member)?->backupCodeHashes);
    }

    public function testAStoredHashIsNotACode(): void
    {
        $member = $this->createMember(['abcde23456']);
        $hash = $member->getTwoFactorState()->backupCodeHashes[0] ?? '';

        self::catch(InvalidTwoFactorCodeException::class, fn () => $this->verify($member, $hash));
    }

    public function testAPlainSha256IsNotAcceptedAnymore(): void
    {
        $member = $this->createMember();
        $this->get(Connection::class)->executeStatement('UPDATE two_factor_member SET backup_codes = ?', [\json_encode([\hash('sha256', 'abcde23456')], \JSON_THROW_ON_ERROR)]);

        self::catch(InvalidTwoFactorCodeException::class, fn () => $this->verify($member, 'abcde23456'));
    }

    public function testTheCodeIsJudgedByTheSavedState(): void
    {
        $member = $this->createMember(['abcde23456']);
        $this->get(Connection::class)->executeStatement("UPDATE two_factor_member SET backup_codes = '[]'");

        self::catch(InvalidTwoFactorCodeException::class, fn () => $this->verify($member, 'abcde23456'));
    }

    public function testAnAccountWithoutTwoFactorAcceptsNoCode(): void
    {
        $member = $this->createMember(isEnabled: false);

        foreach (['', '000000', self::codeAt('now')] as $code) {
            self::catch(InvalidTwoFactorCodeException::class, fn () => $this->verify($member, $code));
        }
    }

    public function testARefusalLeavesTheAccountManaged(): void
    {
        $member = $this->createMember();

        self::catch(InvalidTwoFactorCodeException::class, fn () => $this->verify($member, 'wrong'));

        self::assertTrue($this->get(EntityManagerInterface::class)->contains($member));
    }

    public function testADetachedAccountIsRefused(): void
    {
        $member = $this->createMember(['abcde23456']);
        $this->get(EntityManagerInterface::class)->clear();

        self::catch(DetachedAccountException::class, fn () => $this->verify($member, 'abcde23456'));

        self::assertCount(1, $this->findState($member)->backupCodeHashes ?? []);
    }

    public function testACodeIsNotVerifiedInsideATransactionThatMayBeRolledBack(): void
    {
        $member = $this->createMember(['abcde23456']);

        self::catch(OpenTransactionException::class, fn () => $this->get(TransactionInterface::class)->run(fn () => $this->verify($member, 'abcde23456')));

        self::assertCount(1, $this->findState($member)->backupCodeHashes ?? []);
    }

    public function testAnEmptySecretIsNotAState(): void
    {
        $this->expectException(InvalidTwoFactorSecretException::class);

        new TwoFactorState('', null, []);
    }

    public function testNoCodeIsLookedAtOnceTheAttemptsAreUsedUp(): void
    {
        $member = $this->createMember(['abcde23456']);
        for ($i = 0; $i < 5; ++$i) {
            self::catch(InvalidTwoFactorCodeException::class, fn () => $this->verify($member, 'wrong'));
        }

        $refusal = self::catch(TooManyTwoFactorAttemptsException::class, fn () => $this->verify($member, 'abcde23456'));

        self::assertGreaterThan(new \DateTimeImmutable(), $refusal->retryAfter);
        self::assertCount(1, $this->findState($member)->backupCodeHashes ?? []);
        $this->verify($this->createMember(['abcde23456']), 'abcde23456');
    }

    public function testTheAttemptsAreSharedWithTheEnrolment(): void
    {
        $member = $this->createMember();
        $enrolment = $this->get(TwoFactorEnrolment::class);
        for ($i = 0; $i < 3; ++$i) {
            self::catch(InvalidTwoFactorCodeException::class, static fn () => $enrolment->confirm($member, self::SECRET, 'wrong'));
        }
        for ($i = 0; $i < 2; ++$i) {
            self::catch(InvalidTwoFactorCodeException::class, fn () => $this->verify($member, 'wrong'));
        }

        self::catch(TooManyTwoFactorAttemptsException::class, fn () => $this->verify($member, 'wrong'));
        self::catch(TooManyTwoFactorAttemptsException::class, static fn () => $enrolment->confirm($member, self::SECRET, self::codeAt('now')));
    }

    public function testOnlyASuccessGivesTheAttemptsBack(): void
    {
        $member = $this->createMember(['abcde23456']);
        self::mockTime('2027-03-01 08:00:00');
        $code = self::codeAt('2027-03-01 08:00:00');
        for ($i = 0; $i < 4; ++$i) {
            self::catch(InvalidTwoFactorCodeException::class, fn () => $this->verify($member, 'wrong'));
        }
        $this->verify($member, $code);

        // A used code proves nothing, somebody may have seen it.
        for ($i = 0; $i < 5; ++$i) {
            self::catch(TwoFactorCodeAlreadyUsedException::class, fn () => $this->verify($member, $code));
        }
        self::catch(TooManyTwoFactorAttemptsException::class, fn () => $this->verify($member, 'abcde23456'));
    }

    private function verify(TwoFactorMember $member, string $code): void
    {
        $this->get(TwoFactorCodeVerifier::class)->verify($member, $code);
    }

    private function reload(TwoFactorMember $member): TwoFactorMember
    {
        $reloaded = $this->get(EntityManagerInterface::class)->find(TwoFactorMember::class, $member->id);
        \assert($reloaded instanceof TwoFactorMember);

        return $reloaded;
    }
}
