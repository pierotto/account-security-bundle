<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Passkey\Application\UseCase;

use Doctrine\ORM\EntityManagerInterface;
use Pierotto\AccountSecurity\Passkey\Application\Dto\IssuedPasskeySetupLink;
use Pierotto\AccountSecurity\Passkey\Application\Link\PasskeySetupLinks;
use Pierotto\AccountSecurity\Passkey\Application\Resolver\PasskeyAccountResolver;
use Pierotto\AccountSecurity\Passkey\Application\Transaction\PasskeyTransaction;
use Pierotto\AccountSecurity\Passkey\Domain\Enum\PasskeyChangeType;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\TicketStorageException;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\UnknownAccountGroupException;
use Pierotto\AccountSecurity\Passkey\Domain\Model\PasskeyAccountInterface;
use Pierotto\AccountSecurity\Passkey\Domain\Repository\PasskeyRepositoryInterface;
use Pierotto\AccountSecurity\Passkey\Domain\ValueObject\PasskeyChange;

/**
 * For a lost device: nothing the account had opens it anymore, only the new link does.
 */
final readonly class ResetPasskeysUseCase
{
    public function __construct(
        private PasskeyRepositoryInterface $passkeyRepository,
        private PasskeyTransaction $passkeyTransaction,
        private PasskeyAccountResolver $passkeyAccountResolver,
        private PasskeySetupLinks $passkeySetupLinks,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @throws TicketStorageException
     * @throws UnknownAccountGroupException
     */
    public function execute(PasskeyAccountInterface $account): IssuedPasskeySetupLink
    {
        $accountId = $account->getAccountId();
        $provider = $this->passkeyAccountResolver->providerOf($accountId->group);

        $this->passkeyTransaction->run($account, function () use ($account, $accountId, $provider): void {
            foreach ($this->passkeyRepository->lockAllOf($accountId) as $passkey) {
                $this->entityManager->remove($passkey);
            }

            $provider->onPasskeyChange($account, new PasskeyChange(PasskeyChangeType::Reset));
            $this->entityManager->flush();
            $this->passkeySetupLinks->revokeAll($accountId);
        });

        return $this->passkeySetupLinks->issue($accountId);
    }
}
