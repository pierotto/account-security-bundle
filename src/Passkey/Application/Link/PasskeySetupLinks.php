<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Passkey\Application\Link;

use Pierotto\AccountSecurity\Passkey\Application\Dto\IssuedPasskeySetupLink;
use Pierotto\AccountSecurity\Passkey\Domain\Enum\PasskeyTicketPurpose;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\TicketStorageException;
use Pierotto\AccountSecurity\Passkey\Domain\Store\PasskeyTicketStoreInterface;
use Pierotto\AccountSecurity\Passkey\Domain\Store\SetupLinkGenerationStoreInterface;
use Pierotto\AccountSecurity\Passkey\Domain\ValueObject\PasskeyTicket;
use Pierotto\AccountSecurity\Shared\Domain\ValueObject\AccountId;

/**
 * A link works until it expires or its generation ends, which a finished setup, a reset and a
 * revocation do for every link of the account.
 */
final readonly class PasskeySetupLinks
{
    /**
     * @param positive-int $ttlSeconds
     */
    public function __construct(
        private PasskeyTicketStoreInterface $passkeyTicketStore,
        private SetupLinkGenerationStoreInterface $setupLinkGenerationStore,
        private int $ttlSeconds,
    ) {
    }

    /**
     * @throws TicketStorageException
     */
    public function issue(AccountId $accountId): IssuedPasskeySetupLink
    {
        $link = $this->passkeyTicketStore->issue(new PasskeyTicket(
            PasskeyTicketPurpose::SetupLink,
            $accountId->group,
            $accountId->id,
            generation: $this->setupLinkGenerationStore->keep($accountId, $this->ttlSeconds),
        ), $this->ttlSeconds);

        return new IssuedPasskeySetupLink($link, $this->ttlSeconds);
    }

    /**
     * The link stays usable, opening the setup page must not spend it.
     */
    public function findAccountId(#[\SensitiveParameter] string $link, string $group): ?AccountId
    {
        $ticket = $this->passkeyTicketStore->find($link);

        if (null === $ticket || null === $ticket->accountId || null === $ticket->generation
            || PasskeyTicketPurpose::SetupLink !== $ticket->purpose || $group !== $ticket->group) {
            return null;
        }

        $accountId = new AccountId($ticket->group, $ticket->accountId);

        return $this->setupLinkGenerationStore->isCurrent($accountId, $ticket->generation) ? $accountId : null;
    }

    /**
     * @throws TicketStorageException
     */
    public function revokeAll(AccountId $accountId): void
    {
        $this->setupLinkGenerationStore->end($accountId);
    }
}
