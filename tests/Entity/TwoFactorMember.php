<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Tests\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Pierotto\AccountSecurity\Shared\Domain\ValueObject\AccountId;
use Pierotto\AccountSecurity\TwoFactor\Domain\Model\TwoFactorAccountInterface;
use Pierotto\AccountSecurity\TwoFactor\Domain\ValueObject\TwoFactorState;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

#[ORM\Entity]
#[ORM\Table(name: 'two_factor_member')]
class TwoFactorMember implements TwoFactorAccountInterface, UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Column(name: 'totp_secret', type: Types::STRING, nullable: true)]
    private ?string $totpSecret = null;

    #[ORM\Column(name: 'totp_time_step', type: Types::INTEGER, nullable: true)]
    private ?int $totpTimeStep = null;

    /** @var list<string> */
    #[ORM\Column(name: 'backup_codes', type: Types::JSON)]
    private array $backupCodes = [];

    /**
     * @param non-empty-string $email
     */
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'id', type: Types::INTEGER)]
        public int $id,
        #[ORM\Column(name: 'email', type: Types::STRING)]
        private string $email,
    ) {
    }

    public function getAccountId(): AccountId
    {
        return new AccountId('two-factor-member', (string) $this->id);
    }

    public function getTwoFactorName(): string
    {
        return $this->email;
    }

    public function getTwoFactorState(): ?TwoFactorState
    {
        return null === $this->totpSecret ? null : new TwoFactorState($this->totpSecret, $this->totpTimeStep, $this->backupCodes);
    }

    public function setTwoFactorState(?TwoFactorState $state): void
    {
        $this->totpSecret = $state?->secret;
        $this->totpTimeStep = $state?->lastTimeStep;
        $this->backupCodes = $state->backupCodeHashes ?? [];
    }

    /**
     * The user is saved in the session, where the secret and the codes do not belong.
     *
     * @return array<mixed>
     */
    public function __serialize(): array
    {
        $data = (array) $this;
        unset($data["\0" . self::class . "\0totpSecret"], $data["\0" . self::class . "\0backupCodes"]);

        return $data;
    }

    public function getUserIdentifier(): string
    {
        return $this->email;
    }

    public function getRoles(): array
    {
        return ['ROLE_USER'];
    }

    public function getPassword(): string
    {
        return 'password';
    }
}
