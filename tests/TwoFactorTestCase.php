<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Tests;

use Doctrine\ORM\EntityManagerInterface;
use OTPHP\TOTP;
use Pierotto\AccountSecurity\Tests\Entity\TwoFactorMember;
use Pierotto\AccountSecurity\TwoFactor\Domain\BackupCode\BackupCodeHasherInterface;
use Pierotto\AccountSecurity\TwoFactor\Domain\ValueObject\TwoFactorState;

abstract class TwoFactorTestCase extends DatabaseTestCase
{
    protected const string SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';

    protected function createKernel(): TestKernel
    {
        return new TestKernel(['two_factor' => TestKernel::TWO_FACTOR], self::getDatabaseUrl());
    }

    /**
     * Its id is random, because the attempts of the earlier tests stay in the cache.
     *
     * @param list<string> $backupCodes
     */
    protected function createMember(array $backupCodes = [], bool $isEnabled = true): TwoFactorMember
    {
        $id = \random_int(1, 2_000_000_000);
        $member = new TwoFactorMember($id, "member{$id}@example.com");
        if ($isEnabled) {
            $member->setTwoFactorState(new TwoFactorState(self::SECRET, null, \array_map($this->get(BackupCodeHasherInterface::class)->hash(...), $backupCodes)));
        }
        $entityManager = $this->get(EntityManagerInterface::class);
        $entityManager->persist($member);
        $entityManager->flush();

        return $member;
    }

    /**
     * What is really saved, not what the entity manager remembers.
     */
    protected function findState(TwoFactorMember $member): ?TwoFactorState
    {
        $entityManager = $this->get(EntityManagerInterface::class);
        $entityManager->clear();
        $saved = $entityManager->find(TwoFactorMember::class, $member->id);
        \assert($saved instanceof TwoFactorMember);

        return $saved->getTwoFactorState();
    }

    protected static function codeAt(string $time, string $secret = self::SECRET): string
    {
        \assert('' !== $secret);
        $timestamp = new \DateTimeImmutable($time)->getTimestamp();
        \assert($timestamp >= 0);

        return TOTP::create($secret)->at($timestamp);
    }
}
