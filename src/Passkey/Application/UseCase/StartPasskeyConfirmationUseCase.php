<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Passkey\Application\UseCase;

use Pierotto\AccountSecurity\Passkey\Application\Challenge\PasskeyChallenges;
use Pierotto\AccountSecurity\Passkey\Application\Dto\PasskeyOptions;
use Pierotto\AccountSecurity\Passkey\Domain\Ceremony\PasskeyCeremonyInterface;
use Pierotto\AccountSecurity\Passkey\Domain\Enum\PasskeyTicketPurpose;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\NoPasskeyToConfirmWithException;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\TicketStorageException;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\UnreadablePasskeyDataException;
use Pierotto\AccountSecurity\Passkey\Domain\Model\PasskeyAccountInterface;
use Pierotto\AccountSecurity\Passkey\Domain\Repository\PasskeyRepositoryInterface;

final readonly class StartPasskeyConfirmationUseCase
{
    public function __construct(
        private PasskeyRepositoryInterface $passkeyRepository,
        private PasskeyCeremonyInterface $passkeyCeremony,
        private PasskeyChallenges $passkeyChallenges,
    ) {
    }

    /**
     * @throws NoPasskeyToConfirmWithException
     * @throws UnreadablePasskeyDataException
     * @throws TicketStorageException
     */
    public function execute(PasskeyAccountInterface $account): PasskeyOptions
    {
        $accountId = $account->getAccountId();
        $passkeys = $this->passkeyRepository->findAllOf($accountId);

        // Options that allow no passkey would let the browser answer with any.
        if ([] === $passkeys) {
            throw new NoPasskeyToConfirmWithException();
        }

        return $this->passkeyChallenges->issueForAccount(
            PasskeyTicketPurpose::ConfirmationChallenge,
            $accountId,
            $this->passkeyCeremony->assertionOptions($passkeys),
        );
    }
}
