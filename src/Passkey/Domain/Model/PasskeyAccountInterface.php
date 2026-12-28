<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Passkey\Domain\Model;

use Pierotto\AccountSecurity\Shared\Domain\ValueObject\AccountId;

/**
 * An account that signs in with passkeys. When it is an entity, its row is locked and read again before
 * its passkeys change.
 */
interface PasskeyAccountInterface
{
    public function getAccountId(): AccountId;

    /**
     * Tells accounts apart when the browser offers more of them, usually the e-mail.
     */
    public function getPasskeyUserName(): string;

    public function getPasskeyDisplayName(): string;

    /**
     * Whether the last passkey may be removed, because the account has a password or another way in.
     */
    public function canSignInWithoutPasskey(): bool;
}
