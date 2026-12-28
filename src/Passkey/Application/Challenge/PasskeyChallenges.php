<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Passkey\Application\Challenge;

use Pierotto\AccountSecurity\Passkey\Application\Dto\PasskeyOptions;
use Pierotto\AccountSecurity\Passkey\Domain\Enum\PasskeyTicketPurpose;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\TicketStorageException;
use Pierotto\AccountSecurity\Passkey\Domain\Store\PasskeyTicketStoreInterface;
use Pierotto\AccountSecurity\Passkey\Domain\ValueObject\PasskeyTicket;
use Pierotto\AccountSecurity\Shared\Domain\ValueObject\AccountId;

/**
 * Hands the options to the browser together with the ticket under which the server remembers them.
 */
final readonly class PasskeyChallenges
{
    public const int TTL_SECONDS = 300;

    public function __construct(
        private PasskeyTicketStoreInterface $passkeyTicketStore,
    ) {
    }

    /**
     * @throws TicketStorageException
     */
    public function issueForAccount(PasskeyTicketPurpose $purpose, AccountId $accountId, string $options): PasskeyOptions
    {
        return $this->issue(new PasskeyTicket($purpose, $accountId->group, $accountId->id, options: $options), $options);
    }

    /**
     * @throws TicketStorageException
     */
    public function issueForSignIn(string $group, string $area, string $options): PasskeyOptions
    {
        return $this->issue(new PasskeyTicket(PasskeyTicketPurpose::SignIn, $group, area: $area, options: $options), $options);
    }

    /**
     * @throws TicketStorageException
     */
    private function issue(PasskeyTicket $ticket, string $options): PasskeyOptions
    {
        return new PasskeyOptions($this->passkeyTicketStore->issue($ticket, self::TTL_SECONDS), $options);
    }
}
