<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Shared\Application\Lock;

use Pierotto\AccountSecurity\Shared\Domain\Exception\LockUnavailableException;
use Symfony\Component\Lock\Exception\ExceptionInterface;
use Symfony\Component\Lock\Exception\LockReleasingException;
use Symfony\Component\Lock\LockFactory;

final readonly class NamedLock
{
    private const string PREFIX = 'account-security-';

    public function __construct(
        private LockFactory $lockFactory,
    ) {
    }

    /**
     * @template T
     *
     * @param \Closure(): T $work
     *
     * @throws LockUnavailableException
     * @throws \Throwable whatever the work throws
     *
     * @return T
     */
    public function run(string $name, \Closure $work): mixed
    {
        $lock = $this->lockFactory->createLock(self::PREFIX . $name);

        try {
            $lock->acquire(blocking: true);
        } catch (ExceptionInterface $e) {
            throw new LockUnavailableException($e);
        }

        try {
            return $work();
        } finally {
            try {
                $lock->release();
            } catch (LockReleasingException) {
                // The work is saved already and the lock expires by itself, symfony/lock has logged it.
            }
        }
    }
}
