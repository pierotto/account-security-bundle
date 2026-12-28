<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Tests\TwoFactor;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Pierotto\AccountSecurity\Tests\Double\LegacyBackupCodeHasher;
use Pierotto\AccountSecurity\Tests\TestKernel;
use Pierotto\AccountSecurity\Tests\TwoFactorTestCase;
use Pierotto\AccountSecurity\TwoFactor\Application\TwoFactorCodeVerifier;
use Pierotto\AccountSecurity\TwoFactor\Application\TwoFactorEnrolment;
use Pierotto\AccountSecurity\TwoFactor\Domain\Exception\InvalidTwoFactorCodeException;
use Pierotto\AccountSecurity\TwoFactor\Domain\ValueObject\TwoFactorState;

#[Group('two-factor')]
final class LegacyBackupCodeTest extends TwoFactorTestCase
{
    protected function createKernel(): TestKernel
    {
        return new TestKernel(
            ['two_factor' => ['legacy_backup_code_hashers' => [LegacyBackupCodeHasher::class]] + TestKernel::TWO_FACTOR],
            self::getDatabaseUrl(),
        );
    }

    public function testACodeHashedByTheApplicationEarlierWorksOnce(): void
    {
        $member = $this->createMember();
        $member->setTwoFactorState(new TwoFactorState(self::SECRET, null, [new LegacyBackupCodeHasher()->hash('ABCD-EFGH'), new LegacyBackupCodeHasher()->hash('JKLM-NPQR')]));
        $this->get(EntityManagerInterface::class)->flush();
        $verifier = $this->get(TwoFactorCodeVerifier::class);

        $verifier->verify($member, 'abcdefgh');

        self::catch(InvalidTwoFactorCodeException::class, static fn () => $verifier->verify($member, 'ABCD-EFGH'));
        self::assertCount(1, $this->findState($member)->backupCodeHashes ?? []);
    }

    public function testNewCodesDoNotUseTheOldHash(): void
    {
        $member = $this->createMember();

        $this->get(TwoFactorEnrolment::class)->regenerateBackupCodes($member);

        foreach ($member->getTwoFactorState()->backupCodeHashes ?? [] as $hash) {
            self::assertStringStartsWith('hmac:', $hash);
        }
    }
}
