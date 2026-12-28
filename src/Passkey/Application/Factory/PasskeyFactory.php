<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Passkey\Application\Factory;

use Pierotto\AccountSecurity\Passkey\Application\Dto\NewPasskey;
use Pierotto\AccountSecurity\Passkey\Domain\Ceremony\PasskeyCeremonyInterface;
use Pierotto\AccountSecurity\Passkey\Domain\Enum\PasskeyTicketPurpose;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\InvalidPasskeyResponseException;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\PasskeyAlreadyRegisteredException;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\PasskeyAnswerRefusedException;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\TicketStorageException;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\UnreadablePasskeyDataException;
use Pierotto\AccountSecurity\Passkey\Domain\Model\PasskeyInterface;
use Pierotto\AccountSecurity\Passkey\Domain\Repository\PasskeyRepositoryInterface;
use Pierotto\AccountSecurity\Passkey\Domain\Store\PasskeyTicketStoreInterface;
use Pierotto\AccountSecurity\Shared\Domain\ValueObject\AccountId;

/**
 * Turns the answer to a registration into a passkey that is not saved yet. The ticket is spent before
 * the answer is checked, so a failed attempt cannot be repeated with it.
 */
final readonly class PasskeyFactory
{
    public function __construct(
        private PasskeyTicketStoreInterface $passkeyTicketStore,
        private PasskeyCeremonyInterface $passkeyCeremony,
        private PasskeyRepositoryInterface $passkeyRepository,
    ) {
    }

    /**
     * @throws PasskeyAnswerRefusedException
     * @throws PasskeyAlreadyRegisteredException
     * @throws UnreadablePasskeyDataException
     * @throws TicketStorageException
     */
    public function create(AccountId $accountId, NewPasskey $input): PasskeyInterface
    {
        $ticket = $this->passkeyTicketStore->take($input->ticket);

        if (null === $ticket || null === $ticket->options || !$ticket->belongsTo(PasskeyTicketPurpose::Registration, $accountId)) {
            throw PasskeyAnswerRefusedException::ticketNotValid();
        }

        try {
            $credential = $this->passkeyCeremony->register($ticket->options, $input->credential);
        } catch (InvalidPasskeyResponseException $e) {
            throw PasskeyAnswerRefusedException::invalidResponse($e);
        }

        if (null !== $this->passkeyRepository->findOneByCredentialId($credential->credentialId)) {
            throw new PasskeyAlreadyRegisteredException();
        }

        return $this->passkeyRepository->create($accountId, $input->name, $credential);
    }
}
