<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Passkey\Application\Confirmation;

use Pierotto\AccountSecurity\Passkey\Domain\Enum\PasskeyTicketPurpose;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\TicketStorageException;
use Pierotto\AccountSecurity\Passkey\Domain\Model\PasskeyInterface;
use Pierotto\AccountSecurity\Passkey\Domain\Repository\PasskeyRepositoryInterface;
use Pierotto\AccountSecurity\Passkey\Domain\Store\PasskeyTicketStoreInterface;
use Pierotto\AccountSecurity\Passkey\Domain\ValueObject\Confirmation;
use Pierotto\AccountSecurity\Passkey\Domain\ValueObject\PasskeyTicket;
use Pierotto\AccountSecurity\Shared\Domain\ValueObject\AccountId;

/**
 * A confirmation serves every sensitive action of the account for a few minutes, so a form refused by
 * validation does not ask again.
 */
final readonly class Confirmations
{
    private const int TTL_SECONDS = 300;

    public function __construct(
        private PasskeyTicketStoreInterface $passkeyTicketStore,
        private PasskeyRepositoryInterface $passkeyRepository,
    ) {
    }

    /**
     * For an action the application confirmed in another way, such as with the password.
     *
     * @param string $proof returned by find(), where the application decides whether it still holds
     *
     * @throws TicketStorageException
     */
    public function issue(AccountId $accountId, string $proof): string
    {
        return $this->save($accountId, proof: $proof);
    }

    /**
     * @throws TicketStorageException
     */
    public function issueForPasskey(PasskeyInterface $passkey): string
    {
        return $this->save($passkey->getAccountId(), passkeyId: (string) $passkey->getId());
    }

    /**
     * Null also when the account does not have the passkey that gave the confirmation anymore: a
     * confirmation by a lost phone must not let anybody add another passkey.
     */
    public function find(#[\SensitiveParameter] string $confirmation, AccountId $accountId): ?Confirmation
    {
        $ticket = $this->passkeyTicketStore->find($confirmation);

        if (null === $ticket || !$ticket->belongsTo(PasskeyTicketPurpose::Confirmation, $accountId)) {
            return null;
        }

        if (null !== $ticket->passkeyId && null === $this->passkeyRepository->findOneOf($accountId, $ticket->passkeyId)) {
            return null;
        }

        return new Confirmation($ticket->passkeyId, $ticket->proof);
    }

    /**
     * @throws TicketStorageException
     */
    private function save(AccountId $accountId, ?string $passkeyId = null, ?string $proof = null): string
    {
        return $this->passkeyTicketStore->issue(
            new PasskeyTicket(PasskeyTicketPurpose::Confirmation, $accountId->group, $accountId->id, passkeyId: $passkeyId, proof: $proof),
            self::TTL_SECONDS,
        );
    }
}
