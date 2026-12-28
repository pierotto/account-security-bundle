<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Passkey\Domain\Model;

use Pierotto\AccountSecurity\Shared\Domain\ValueObject\AccountId;
use Pierotto\SymfonyCore\Domain\Identity\HasUuidInterface;
use Pierotto\SymfonyCore\Domain\Timestamp\CreatedAtInterface;

/**
 * The credential id and the user handle are binary in WebAuthn. They are kept as base64url without
 * padding, the form in which the browser sends them.
 */
interface PasskeyInterface extends HasUuidInterface, CreatedAtInterface
{
    public const int NAME_MAX_LENGTH = 100;

    public function getAccountId(): AccountId;

    public function getUserHandle(): string;

    public function getCredentialId(): string;

    /**
     * JSON of the credential record: the public key, the signature counter and the flags.
     */
    public function getCredential(): string;

    public function getName(): string;

    public function setName(string $name): void;

    public function getLastUsedAt(): ?\DateTimeImmutable;

    public function recordUse(string $credential, \DateTimeImmutable $usedAt): void;
}
