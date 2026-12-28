<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Passkey\Application\UseCase;

use Doctrine\ORM\EntityManagerInterface;
use Pierotto\AccountSecurity\Passkey\Application\Resolver\PasskeyAccountResolver;
use Pierotto\AccountSecurity\Passkey\Application\Transaction\PasskeyTransaction;
use Pierotto\AccountSecurity\Passkey\Domain\Enum\PasskeyChangeType;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\LastPasskeyException;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\PasskeyNotFoundException;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\UnknownAccountGroupException;
use Pierotto\AccountSecurity\Passkey\Domain\Model\PasskeyAccountInterface;
use Pierotto\AccountSecurity\Passkey\Domain\Repository\PasskeyRepositoryInterface;
use Pierotto\AccountSecurity\Passkey\Domain\ValueObject\PasskeyChange;

final readonly class RemovePasskeyUseCase
{
    public function __construct(
        private PasskeyRepositoryInterface $passkeyRepository,
        private PasskeyTransaction $passkeyTransaction,
        private PasskeyAccountResolver $passkeyAccountResolver,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @throws PasskeyNotFoundException
     * @throws LastPasskeyException
     * @throws UnknownAccountGroupException
     */
    public function execute(PasskeyAccountInterface $account, string $id): void
    {
        $accountId = $account->getAccountId();
        $provider = $this->passkeyAccountResolver->providerOf($accountId->group);

        $refusal = $this->passkeyTransaction->run($account, function () use ($account, $accountId, $provider, $id): LastPasskeyException|PasskeyNotFoundException|null {
            $passkeys = $this->passkeyRepository->lockAllOf($accountId);
            $passkey = $this->passkeyRepository->findOneOf($accountId, $id);

            if (null === $passkey) {
                return new PasskeyNotFoundException();
            }

            if (1 === \count($passkeys) && !$account->canSignInWithoutPasskey()) {
                return new LastPasskeyException();
            }

            $this->entityManager->remove($passkey);
            $provider->onPasskeyChange($account, new PasskeyChange(PasskeyChangeType::Removed, $passkey));

            return null;
        });

        if (null !== $refusal) {
            throw $refusal;
        }
    }
}
