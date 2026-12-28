<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Tests\TwoFactor;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Group;
use Pierotto\AccountSecurity\Tests\TwoFactorTestCase;
use Pierotto\AccountSecurity\TwoFactor\Application\TwoFactorCodeVerifier;
use Pierotto\AccountSecurity\TwoFactor\Application\TwoFactorEnrolment;
use Pierotto\AccountSecurity\TwoFactor\Domain\Exception\InvalidTwoFactorCodeException;
use Pierotto\AccountSecurity\TwoFactor\Domain\Exception\TwoFactorCodeAlreadyUsedException;
use Pierotto\AccountSecurity\TwoFactor\Domain\Exception\TwoFactorNotEnabledException;
use Pierotto\SymfonyCore\Domain\Transaction\TransactionInterface;

#[Group('two-factor')]
final class TwoFactorEnrolmentTest extends TwoFactorTestCase
{
    public function testTurnsTwoFactorOnOnlyAfterACodeOfTheNewApp(): void
    {
        self::mockTime('2027-03-01 08:00:00');
        $member = $this->createMember(isEnabled: false);
        $enrolment = $this->getEnrolment();

        $setup = $enrolment->start($member);
        self::assertStringContainsString($setup->secret, $setup->provisioningUri);
        self::assertStringContainsString(\rawurlencode($member->getTwoFactorName()), $setup->provisioningUri);
        self::catch(InvalidTwoFactorCodeException::class, static fn () => $enrolment->confirm($member, $setup->secret, self::codeAt('2027-03-01 08:00:00')));
        self::assertNull($member->getTwoFactorState());

        $codes = $this->get(TransactionInterface::class)->run(
            static fn (): array => $enrolment->confirm($member, $setup->secret, self::codeAt('2027-03-01 08:00:00', $setup->secret)),
            $member,
        );

        $state = $this->findState($member);
        self::assertSame($setup->secret, $state?->secret);
        self::assertCount(10, $state->backupCodeHashes);
        self::assertCount(10, \array_unique($codes));
        foreach ($codes as $code) {
            self::assertMatchesRegularExpression('/^[a-hjkmnp-z2-9]{10}$/', $code);
            self::assertStringNotContainsString($code, \implode(' ', $state->backupCodeHashes));
        }
    }

    public function testTheCodeThatConfirmedTheAppDoesNotSignIn(): void
    {
        self::mockTime('2027-03-01 08:00:00');
        $member = $this->createMember(isEnabled: false);
        $code = self::codeAt('2027-03-01 08:00:00');
        $codes = $this->get(TransactionInterface::class)->run(fn (): array => $this->getEnrolment()->confirm($member, self::SECRET, $code), $member);
        $verifier = $this->get(TwoFactorCodeVerifier::class);

        self::catch(TwoFactorCodeAlreadyUsedException::class, static fn () => $verifier->verify($member, $code));
        $verifier->verify($member, $codes[0]);
    }

    public function testAUsedCodeDoesNotGiveNewBackupCodes(): void
    {
        self::mockTime('2027-03-01 08:00:00');
        $member = $this->createMember(['abcde23456']);
        $code = self::codeAt('2027-03-01 08:00:00');
        $this->get(TwoFactorCodeVerifier::class)->verify($member, $code);
        $state = $member->getTwoFactorState();

        self::catch(TwoFactorCodeAlreadyUsedException::class, fn () => $this->getEnrolment()->confirm($member, self::SECRET, $code));

        self::assertEquals($state, $member->getTwoFactorState());
    }

    public function testNewBackupCodesReplaceTheEarlierOnesAndKeepTheApp(): void
    {
        self::mockTime('2027-03-01 08:00:00');
        $member = $this->createMember(['abcde23456']);
        $verifier = $this->get(TwoFactorCodeVerifier::class);
        $code = self::codeAt('2027-03-01 08:00:00');
        $verifier->verify($member, $code);

        $codes = $this->get(TransactionInterface::class)->run(fn (): array => $this->getEnrolment()->regenerateBackupCodes($member), $member);

        self::catch(InvalidTwoFactorCodeException::class, static fn () => $verifier->verify($member, 'abcde23456'));
        self::catch(TwoFactorCodeAlreadyUsedException::class, static fn () => $verifier->verify($member, $code));
        $verifier->verify($member, $codes[9]);
    }

    public function testACodeUsedMeanwhileIsNotForgotten(): void
    {
        $member = $this->createMember();
        // Another request used a code since the account was read.
        $this->get(Connection::class)->executeStatement('UPDATE two_factor_member SET totp_time_step = 99');

        $this->get(TransactionInterface::class)->run(fn (): array => $this->getEnrolment()->regenerateBackupCodes($member), $member);

        self::assertSame(99, $this->findState($member)?->lastTimeStep);
    }

    public function testConfirmingTheAppGivesTheAttemptsBack(): void
    {
        self::mockTime('2027-03-01 08:00:00');
        $member = $this->createMember(isEnabled: false);
        $refuse = fn () => self::catch(InvalidTwoFactorCodeException::class, fn () => $this->getEnrolment()->confirm($member, self::SECRET, 'wrong'));
        for ($i = 0; $i < 4; ++$i) {
            $refuse();
        }

        $this->getEnrolment()->confirm($member, self::SECRET, self::codeAt('2027-03-01 08:00:00'));

        for ($i = 0; $i < 5; ++$i) {
            $refuse();
        }
    }

    public function testDisablingEndsTheAppAndTheBackupCodes(): void
    {
        $member = $this->createMember(['abcde23456']);

        $this->get(TransactionInterface::class)->run(fn () => $this->getEnrolment()->disable($member), $member);

        self::assertNull($this->findState($member));
        $disabled = $this->createMember(isEnabled: false);
        self::catch(TwoFactorNotEnabledException::class, fn () => $this->getEnrolment()->regenerateBackupCodes($disabled));
    }

    private function getEnrolment(): TwoFactorEnrolment
    {
        return $this->get(TwoFactorEnrolment::class);
    }
}
