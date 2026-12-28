<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Passkey\Domain\ValueObject;

use Pierotto\AccountSecurity\Passkey\Domain\Enum\PasskeyTicketPurpose;
use Pierotto\AccountSecurity\Shared\Domain\ValueObject\AccountId;

/**
 * A ticket for a sign-in has no account yet, only a group and an area. Every other ticket names its account.
 */
final readonly class PasskeyTicket
{
    public function __construct(
        public PasskeyTicketPurpose $purpose,
        public string $group,
        public ?string $accountId = null,
        public string $area = '',
        public ?string $options = null,
        public ?string $passkeyId = null,
        public ?string $proof = null,
        public ?string $generation = null,
    ) {
    }

    public function belongsTo(PasskeyTicketPurpose $purpose, AccountId $accountId): bool
    {
        return $purpose === $this->purpose
            && $accountId->group === $this->group
            && $accountId->id === $this->accountId;
    }
}
