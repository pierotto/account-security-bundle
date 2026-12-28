<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\TwoFactor\Application\Limiter;

use Pierotto\AccountSecurity\Shared\Application\Lock\NamedLock;
use Pierotto\AccountSecurity\Shared\Domain\Exception\LockUnavailableException;
use Pierotto\AccountSecurity\Shared\Domain\ValueObject\AccountId;
use Pierotto\AccountSecurity\TwoFactor\Domain\Exception\TooManyTwoFactorAttemptsException;
use Psr\Log\LoggerInterface;
use Symfony\Component\Lock\Exception\ExceptionInterface;
use Symfony\Component\RateLimiter\RateLimit;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * One budget of attempts for every place that asks the account for a code, otherwise a code could be
 * guessed at the one with the most room.
 */
final readonly class TwoFactorAttempts
{
    public function __construct(
        private RateLimiterFactoryInterface $rateLimiterFactory,
        private NamedLock $namedLock,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * Before the code is looked at, so that requests at once cannot all pass on the last attempt. The
     * lock is ours because the one of the limiter is optional in the application. When it has one, that
     * one may fail too.
     *
     * @throws LockUnavailableException
     * @throws TooManyTwoFactorAttemptsException
     */
    public function spend(AccountId $accountId): void
    {
        try {
            $limit = $this->namedLock->run(
                $this->nameOf($accountId),
                fn (): RateLimit => $this->rateLimiterFactory->create($accountId->hash())->consume(),
            );
        } catch (ExceptionInterface $e) {
            throw new LockUnavailableException($e);
        }

        if (!$limit->isAccepted()) {
            throw new TooManyTwoFactorAttemptsException($limit->getRetryAfter());
        }
    }

    /**
     * A failure is only logged: the code is spent already and must not be refused. The attempts come back
     * by themselves later.
     */
    public function giveBack(AccountId $accountId): void
    {
        try {
            $this->namedLock->run(
                $this->nameOf($accountId),
                fn () => $this->rateLimiterFactory->create($accountId->hash())->reset(),
            );
        } catch (ExceptionInterface|LockUnavailableException $e) {
            $this->logger->warning('Attempts to give a two-factor code were not given back.', ['exception' => $e]);
        }
    }

    private function nameOf(AccountId $accountId): string
    {
        return 'two-factor-attempts-' . $accountId->hash();
    }
}
