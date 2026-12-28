<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Passkey\Application\Transaction;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\DetachedAccountException;
use Pierotto\AccountSecurity\Passkey\Domain\Model\PasskeyAccountInterface;
use Pierotto\AccountSecurity\Shared\Application\Lock\NamedLock;
use Pierotto\AccountSecurity\Shared\Domain\Exception\LockUnavailableException;
use Pierotto\SymfonyCore\Domain\Exception\EntityNotFoundException;
use Pierotto\SymfonyCore\Domain\Transaction\TransactionInterface;

/**
 * Changes to the passkeys of one account wait for each other here, so nobody decides by a passkey that
 * is just being removed. The row of the account is the lock. An account without a row gets a named lock,
 * the rows of its passkeys would not do: it may have none, and two transactions that lock the same
 * empty range and then insert into it end in a deadlock.
 */
final readonly class PasskeyTransaction
{
    public function __construct(
        private TransactionInterface $transaction,
        private EntityManagerInterface $entityManager,
        private ManagerRegistry $managerRegistry,
        private NamedLock $namedLock,
    ) {
    }

    /**
     * A refusal has to be returned: an exception detaches every entity, see TransactionInterface.
     *
     * @template T
     *
     * @param \Closure(): T $work
     *
     * @throws DetachedAccountException
     * @throws EntityNotFoundException when the account was deleted
     * @throws LockUnavailableException
     * @throws \Throwable whatever the work or saving throws
     *
     * @return T
     */
    public function run(PasskeyAccountInterface $account, \Closure $work): mixed
    {
        if ($this->entityManager->contains($account)) {
            return $this->transaction->run($work, $account);
        }

        if (null !== $this->managerRegistry->getManagerForClass($account::class)) {
            throw new DetachedAccountException();
        }

        return $this->namedLock->run(
            'passkeys-' . $account->getAccountId()->hash(),
            fn (): mixed => $this->transaction->run($work),
        );
    }
}
