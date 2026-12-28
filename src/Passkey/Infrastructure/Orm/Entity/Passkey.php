<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Passkey\Infrastructure\Orm\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Pierotto\AccountSecurity\Passkey\Domain\Model\PasskeyInterface;
use Pierotto\AccountSecurity\Passkey\Domain\ValueObject\PasskeyCredential;
use Pierotto\AccountSecurity\Passkey\Infrastructure\Orm\Repository\PasskeyRepository;
use Pierotto\AccountSecurity\Shared\Domain\ValueObject\AccountId;
use Pierotto\SymfonyCore\Infrastructure\Orm\Mapping\UuidIdTrait;

/**
 * The base64url columns are ascii_bin: a collation that ignores case would take two credentials for
 * one. 1364 characters hold the longest credential id WebAuthn allows, 43 the longest user handle the
 * package creates.
 */
#[ORM\Entity(repositoryClass: PasskeyRepository::class)]
#[ORM\Table(name: self::TABLE)]
#[ORM\Index(name: self::ACCOUNT_INDEX, columns: ['account_group', 'account_id'])]
#[ORM\UniqueConstraint(name: 'uniq_account_passkeys_credential_id', columns: ['credential_id'])]
class Passkey implements PasskeyInterface
{
    use UuidIdTrait;

    public const string TABLE = 'account_passkeys';

    public const string ACCOUNT_INDEX = 'idx_account_passkeys_account';

    private const array ASCII = ['charset' => 'ascii', 'collation' => 'ascii_bin'];

    #[ORM\Column(name: 'account_group', type: Types::STRING, length: AccountId::GROUP_MAX_LENGTH, options: self::ASCII)]
    private string $accountGroup;

    #[ORM\Column(name: 'account_id', type: Types::STRING, length: AccountId::ID_MAX_LENGTH, options: self::ASCII)]
    private string $accountId;

    #[ORM\Column(name: 'user_handle', type: Types::STRING, length: 43, options: self::ASCII)]
    private string $userHandle;

    #[ORM\Column(name: 'credential_id', type: Types::STRING, length: 1364, options: self::ASCII)]
    private string $credentialId;

    #[ORM\Column(name: 'credential', type: Types::TEXT)]
    private string $credential;

    #[ORM\Column(name: 'last_used_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $lastUsedAt = null;

    #[ORM\Column(name: 'created_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $createdAt = null;

    public function __construct(
        AccountId $accountId,
        #[ORM\Column(name: 'name', type: Types::STRING, length: self::NAME_MAX_LENGTH)]
        private string $name,
        PasskeyCredential $credential,
    ) {
        $this->accountGroup = $accountId->group;
        $this->accountId = $accountId->id;
        $this->userHandle = $credential->userHandle;
        $this->credentialId = $credential->credentialId;
        $this->credential = $credential->credential;
    }

    public function getAccountId(): AccountId
    {
        return new AccountId($this->accountGroup, $this->accountId);
    }

    public function getUserHandle(): string
    {
        return $this->userHandle;
    }

    public function getCredentialId(): string
    {
        return $this->credentialId;
    }

    public function getCredential(): string
    {
        return $this->credential;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): void
    {
        $this->name = $name;
    }

    public function getLastUsedAt(): ?\DateTimeImmutable
    {
        return $this->lastUsedAt;
    }

    public function recordUse(string $credential, \DateTimeImmutable $usedAt): void
    {
        $this->credential = $credential;
        $this->lastUsedAt = $usedAt;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTimeImmutable $createdAt): void
    {
        $this->createdAt = $createdAt;
    }
}
