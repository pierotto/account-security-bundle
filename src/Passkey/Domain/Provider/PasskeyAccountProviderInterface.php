<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Passkey\Domain\Provider;

use Pierotto\AccountSecurity\Passkey\Domain\Exception\PasskeyAccountRefusedException;
use Pierotto\AccountSecurity\Passkey\Domain\Model\PasskeyAccountInterface;
use Pierotto\AccountSecurity\Passkey\Domain\ValueObject\PasskeyChange;

/**
 * One per group of accounts, implemented by the application.
 */
interface PasskeyAccountProviderInterface
{
    public function group(): string;

    /**
     * @throws PasskeyAccountRefusedException when the account exists but may not sign in
     */
    public function find(string $id): ?PasskeyAccountInterface;

    /**
     * Called inside the transaction that changes the passkeys, for what has to be saved with it: ending
     * sessions, dropping the password. It does not flush. Mail and other systems wait for the result of
     * the use case.
     */
    public function onPasskeyChange(PasskeyAccountInterface $account, PasskeyChange $change): void;
}
