<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Passkey\Application\UseCase;

use Pierotto\AccountSecurity\Passkey\Application\Confirmation\Confirmations;
use Pierotto\AccountSecurity\Passkey\Application\Dto\PasskeyAnswer;
use Pierotto\AccountSecurity\Passkey\Application\Transaction\PasskeyUseTransaction;
use Pierotto\AccountSecurity\Passkey\Domain\Ceremony\PasskeyCeremonyInterface;
use Pierotto\AccountSecurity\Passkey\Domain\Enum\PasskeyTicketPurpose;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\InvalidPasskeyResponseException;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\PasskeyAnswerRefusedException;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\PasskeyNotFoundException;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\TicketStorageException;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\UnreadablePasskeyDataException;
use Pierotto\AccountSecurity\Passkey\Domain\Model\PasskeyAccountInterface;
use Pierotto\AccountSecurity\Passkey\Domain\Model\PasskeyInterface;
use Pierotto\AccountSecurity\Passkey\Domain\Repository\PasskeyRepositoryInterface;
use Pierotto\AccountSecurity\Passkey\Domain\Store\PasskeyTicketStoreInterface;
use Pierotto\AccountSecurity\Shared\Domain\ValueObject\AccountId;
use Pierotto\SymfonyCore\Domain\Exception\EntityNotFoundException;

final readonly class ConfirmWithPasskeyUseCase
{
    public function __construct(
        private PasskeyTicketStoreInterface $passkeyTicketStore,
        private PasskeyCeremonyInterface $passkeyCeremony,
        private PasskeyRepositoryInterface $passkeyRepository,
        private PasskeyUseTransaction $passkeyUseTransaction,
        private Confirmations $confirmations,
    ) {
    }

    /**
     * @throws EntityNotFoundException when the account was deleted
     * @throws PasskeyAnswerRefusedException
     * @throws UnreadablePasskeyDataException
     * @throws TicketStorageException
     *
     * @return string the confirmation, for Confirmations::find()
     */
    public function execute(PasskeyAccountInterface $account, PasskeyAnswer $input): string
    {
        $accountId = $account->getAccountId();
        $ticket = $this->passkeyTicketStore->take($input->ticket);

        if (null === $ticket || null === $ticket->options || !$ticket->belongsTo(PasskeyTicketPurpose::ConfirmationChallenge, $accountId)) {
            throw PasskeyAnswerRefusedException::ticketNotValid();
        }

        $passkey = $this->findPasskey($accountId, $input->credential);

        try {
            $this->passkeyUseTransaction->run($account, $passkey, $ticket->options, $input->credential);
        } catch (InvalidPasskeyResponseException $e) {
            throw PasskeyAnswerRefusedException::invalidResponse($e, $passkey);
        } catch (PasskeyNotFoundException) {
            throw PasskeyAnswerRefusedException::passkeyOfAnotherAccount(null);
        }

        return $this->confirmations->issueForPasskey($passkey);
    }

    /**
     * @throws PasskeyAnswerRefusedException
     */
    private function findPasskey(AccountId $accountId, string $credential): PasskeyInterface
    {
        try {
            $credentialId = $this->passkeyCeremony->credentialIdOf($credential);
        } catch (InvalidPasskeyResponseException $e) {
            throw PasskeyAnswerRefusedException::unreadableResponse($e);
        }

        $passkey = $this->passkeyRepository->findOneByCredentialId($credentialId);

        if (null === $passkey || !$passkey->getAccountId()->equals($accountId)) {
            throw PasskeyAnswerRefusedException::passkeyOfAnotherAccount($passkey);
        }

        return $passkey;
    }
}
