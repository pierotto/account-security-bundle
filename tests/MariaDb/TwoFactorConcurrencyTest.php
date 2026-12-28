<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Tests\MariaDb;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Group;
use Pierotto\AccountSecurity\Tests\TestKernel;
use Pierotto\AccountSecurity\Tests\TwoFactorTestCase;
use Pierotto\AccountSecurity\TwoFactor\Domain\Exception\InvalidTwoFactorCodeException;
use Pierotto\AccountSecurity\TwoFactor\Domain\Exception\TooManyTwoFactorAttemptsException;
use Pierotto\AccountSecurity\TwoFactor\Domain\Exception\TwoFactorCodeAlreadyUsedException;

/**
 * Real requests at once, each in a process and on a connection of its own.
 */
#[Group('two-factor')]
final class TwoFactorConcurrencyTest extends TwoFactorTestCase
{
    use RunsAtOnce;

    /** The processes start for a while, the code must not expire meanwhile. */
    public const array CONFIG = ['two_factor' => ['leeway' => 29] + TestKernel::TWO_FACTOR];

    private const int ROUNDS = 5;

    protected function createKernel(): TestKernel
    {
        return new TestKernel(self::CONFIG, self::getDatabaseUrl());
    }

    public function testACodeOfTheAppWorksOnce(): void
    {
        for ($round = 0; $round < self::ROUNDS; ++$round) {
            $this->replaceMember();

            $this->assertOutcomes([1, TwoFactorCodeAlreadyUsedException::class => 3], $this->runAtOnce(\array_fill(0, 4, ['two-factor', self::codeAt('now')])));
        }
    }

    public function testABackupCodeWorksOnce(): void
    {
        for ($round = 0; $round < self::ROUNDS; ++$round) {
            $this->replaceMember();

            $this->assertOutcomes([1, InvalidTwoFactorCodeException::class => 3], $this->runAtOnce(\array_fill(0, 4, ['two-factor', 'abcde23456'])));
        }
    }

    public function testDifferentBackupCodesAreAllSpent(): void
    {
        for ($round = 0; $round < self::ROUNDS; ++$round) {
            $this->replaceMember();

            $this->assertOutcomes([2], $this->runAtOnce([['two-factor', 'abcde23456'], ['two-factor', 'fghjk23456']]));
            $this->assertOutcomes([0, InvalidTwoFactorCodeException::class => 2], $this->runAtOnce([['two-factor', 'abcde23456'], ['two-factor', 'fghjk23456']]));
        }
    }

    public function testAttemptsAtOnceDoNotExceedTheLimit(): void
    {
        for ($round = 0; $round < self::ROUNDS; ++$round) {
            $this->replaceMember();

            $this->assertOutcomes(
                [0, InvalidTwoFactorCodeException::class => 5, TooManyTwoFactorAttemptsException::class => 7],
                $this->runAtOnce(\array_fill(0, 12, ['two-factor', 'wrong'])),
            );
        }
    }

    private function replaceMember(): void
    {
        $this->get(Connection::class)->executeStatement('DELETE FROM two_factor_member');
        $this->createMember(['abcde23456', 'fghjk23456']);
    }

    /**
     * @param array<int|string, int> $expected how many were done, and how many ended with each exception
     * @param list<string> $outcomes
     */
    private function assertOutcomes(array $expected, array $outcomes): void
    {
        $actual = [\count(\array_filter($outcomes, static fn (string $outcome): bool => \str_ends_with($outcome, ' done')))];
        foreach (\array_keys($expected) as $class) {
            if (\is_string($class)) {
                $actual[$class] = \count(\array_filter($outcomes, static fn (string $outcome): bool => \str_contains($outcome, $class)));
            }
        }

        self::assertSame($expected, $actual, \implode("\n", $outcomes));
    }
}
