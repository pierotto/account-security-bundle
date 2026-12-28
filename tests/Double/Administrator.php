<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Tests\Double;

use Pierotto\AccountSecurity\Passkey\Domain\Model\PasskeyAccountInterface;
use Pierotto\AccountSecurity\Shared\Domain\ValueObject\AccountId;

/**
 * An account that is not in the database.
 */
final readonly class Administrator implements PasskeyAccountInterface
{
    public function __construct(private string $id)
    {
    }

    public function getAccountId(): AccountId
    {
        return new AccountId(AdministratorProvider::GROUP, $this->id);
    }

    public function getPasskeyUserName(): string
    {
        return $this->id;
    }

    public function getPasskeyDisplayName(): string
    {
        return 'Administrator';
    }

    public function canSignInWithoutPasskey(): bool
    {
        return false;
    }
}
