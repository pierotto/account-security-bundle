<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Passkey\Application\UseCase;

use Doctrine\ORM\EntityManagerInterface;
use Pierotto\AccountSecurity\Passkey\Application\Link\PasskeySetupLinks;
use Pierotto\AccountSecurity\Passkey\Application\Transaction\PasskeyTransaction;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\TicketStorageException;
use Pierotto\AccountSecurity\Passkey\Domain\Model\PasskeyAccountInterface;
use Pierotto\AccountSecurity\Passkey\Domain\Repository\PasskeyRepositoryInterface;

/**
 * For an account that is being deleted or taken over by an administrator. The provider is not called, the
 * caller does the rest.
 */
final readonly class RemoveAllPasskeysUseCase
{
    public function __construct(
        private PasskeyRepositoryInterface $passkeyRepository,
        private PasskeyTransaction $passkeyTransaction,
        private PasskeySetupLinks $passkeySetupLinks,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * Inside a transaction of the application call it first: unsaved changes of the account are lost.
     *
     * @throws TicketStorageException
     */
    public function execute(PasskeyAccountInterface $account): int
    {
        $accountId = $account->getAccountId();

        return $this->passkeyTransaction->run($account, function () use ($accountId): int {
            $passkeys = $this->passkeyRepository->lockAllOf($accountId);
            foreach ($passkeys as $passkey) {
                $this->entityManager->remove($passkey);
            }

            $this->entityManager->flush();
            $this->passkeySetupLinks->revokeAll($accountId);

            return \count($passkeys);
        });
    }
}
