<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Tests\TwoFactor;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Pierotto\AccountSecurity\Shared\Application\Lock\NamedLock;
use Pierotto\AccountSecurity\Shared\Domain\Exception\LockUnavailableException;
use Pierotto\AccountSecurity\Shared\Domain\ValueObject\AccountId;
use Pierotto\AccountSecurity\TwoFactor\Application\Limiter\TwoFactorAttempts;
use Psr\Log\LoggerInterface;
use Symfony\Component\Lock\Exception\LockAcquiringException;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\PersistingStoreInterface;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;

#[Group('two-factor')]
final class TwoFactorAttemptsTest extends TestCase
{
    /**
     * The limiter of the application may have a lock of its own.
     */
    #[TestWith([true, false])]
    #[TestWith([false, true])]
    public function testWithoutALockNoAttemptIsAllowedButASuccessStands(bool $isOursBroken, bool $isTheOneOfTheLimiterBroken): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning');
        $limiterFactory = new RateLimiterFactory(
            ['id' => 'test', 'policy' => 'sliding_window', 'limit' => 5, 'interval' => '15 minutes'],
            new InMemoryStorage(),
            $this->createLockFactory($isTheOneOfTheLimiterBroken),
        );
        $attempts = new TwoFactorAttempts($limiterFactory, new NamedLock($this->createLockFactory($isOursBroken)), $logger);
        $accountId = new AccountId('member', '1');

        $attempts->giveBack($accountId);

        $this->expectException(LockUnavailableException::class);
        $attempts->spend($accountId);
    }

    private function createLockFactory(bool $isBroken): LockFactory
    {
        $store = self::createStub(PersistingStoreInterface::class);
        if ($isBroken) {
            $store->method('save')->willThrowException(new LockAcquiringException());
        }

        return new LockFactory($store);
    }
}
