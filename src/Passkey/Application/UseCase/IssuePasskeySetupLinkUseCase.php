<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Passkey\Application\UseCase;

use Pierotto\AccountSecurity\Passkey\Application\Dto\IssuedPasskeySetupLink;
use Pierotto\AccountSecurity\Passkey\Application\Link\PasskeySetupLinks;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\TicketStorageException;
use Pierotto\AccountSecurity\Passkey\Domain\Model\PasskeyAccountInterface;

final readonly class IssuePasskeySetupLinkUseCase
{
    public function __construct(
        private PasskeySetupLinks $passkeySetupLinks,
    ) {
    }

    /**
     * The passkeys the account has keep working until the link is used.
     *
     * @throws TicketStorageException
     */
    public function execute(PasskeyAccountInterface $account): IssuedPasskeySetupLink
    {
        return $this->passkeySetupLinks->issue($account->getAccountId());
    }
}
