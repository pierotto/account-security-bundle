<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\TwoFactor\Domain\ValueObject;

use Pierotto\AccountSecurity\TwoFactor\Domain\Exception\InvalidTwoFactorSecretException;

final readonly class TwoFactorState
{
    /**
     * @param int|null $lastTimeStep of the last code of the app that was used
     * @param list<string> $backupCodeHashes of the codes not used yet
     *
     * @throws InvalidTwoFactorSecretException
     */
    public function __construct(
        #[\SensitiveParameter]
        public string $secret,
        public ?int $lastTimeStep,
        public array $backupCodeHashes,
    ) {
        if ('' === $secret) {
            throw new InvalidTwoFactorSecretException();
        }
    }

    public function isUsed(int $timeStep): bool
    {
        return null !== $this->lastTimeStep && $timeStep <= $this->lastTimeStep;
    }

    public function withLastTimeStep(int $timeStep): self
    {
        return new self($this->secret, $timeStep, $this->backupCodeHashes);
    }

    /**
     * @param list<string> $backupCodeHashes
     */
    public function withBackupCodeHashes(array $backupCodeHashes): self
    {
        return new self($this->secret, $this->lastTimeStep, $backupCodeHashes);
    }
}
