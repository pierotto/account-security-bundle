<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Tests\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Pierotto\AccountSecurity\Passkey\Domain\Model\PasskeyAccountInterface;
use Pierotto\AccountSecurity\Shared\Domain\ValueObject\AccountId;
use Pierotto\AccountSecurity\Tests\Double\MemberProvider;

/**
 * An account in the database.
 */
#[ORM\Entity]
#[ORM\Table(name: 'member')]
class Member implements PasskeyAccountInterface
{
    #[ORM\Column(name: 'has_password', type: Types::BOOLEAN)]
    public bool $hasPassword = false;

    #[ORM\Column(name: 'session_version', type: Types::INTEGER)]
    public int $sessionVersion = 0;

    #[ORM\Column(name: 'blocked', type: Types::BOOLEAN)]
    public bool $isBlocked = false;

    public function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'id', type: Types::INTEGER)]
        public int $id,
    ) {
    }

    public function getAccountId(): AccountId
    {
        return new AccountId(MemberProvider::GROUP, (string) $this->id);
    }

    public function getPasskeyUserName(): string
    {
        return 'member' . $this->id . '@example.com';
    }

    public function getPasskeyDisplayName(): string
    {
        return 'Member ' . $this->id;
    }

    public function canSignInWithoutPasskey(): bool
    {
        return $this->hasPassword;
    }
}
