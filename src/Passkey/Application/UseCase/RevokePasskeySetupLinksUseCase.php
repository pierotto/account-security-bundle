<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Passkey\Application\UseCase;

use Pierotto\AccountSecurity\Passkey\Application\Link\PasskeySetupLinks;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\TicketStorageException;
use Pierotto\AccountSecurity\Shared\Domain\ValueObject\AccountId;

final readonly class RevokePasskeySetupLinksUseCase
{
    public function __construct(
        private PasskeySetupLinks $passkeySetupLinks,
    ) {
    }

    /**
     * @throws TicketStorageException
     */
    public function execute(AccountId $accountId): void
    {
        $this->passkeySetupLinks->revokeAll($accountId);
    }
}
