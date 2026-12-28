<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Passkey\Application\UseCase;

use Pierotto\AccountSecurity\Passkey\Application\Transaction\PasskeyTransaction;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\PasskeyNotFoundException;
use Pierotto\AccountSecurity\Passkey\Domain\Model\PasskeyAccountInterface;
use Pierotto\AccountSecurity\Passkey\Domain\Model\PasskeyInterface;
use Pierotto\AccountSecurity\Passkey\Domain\Repository\PasskeyRepositoryInterface;

final readonly class RenamePasskeyUseCase
{
    public function __construct(
        private PasskeyRepositoryInterface $passkeyRepository,
        private PasskeyTransaction $passkeyTransaction,
    ) {
    }

    /**
     * @throws PasskeyNotFoundException
     */
    public function execute(PasskeyAccountInterface $account, string $id, string $name): PasskeyInterface
    {
        $accountId = $account->getAccountId();

        $passkey = $this->passkeyTransaction->run($account, function () use ($accountId, $id, $name): ?PasskeyInterface {
            $this->passkeyRepository->lockAllOf($accountId);
            $passkey = $this->passkeyRepository->findOneOf($accountId, $id);
            $passkey?->setName($name);

            return $passkey;
        });

        return $passkey ?? throw new PasskeyNotFoundException();
    }
}
