<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Passkey\Domain\ValueObject;

/**
 * What a registration proved. The forms are those of PasskeyInterface.
 */
final readonly class PasskeyCredential
{
    public function __construct(
        public string $credentialId,
        public string $userHandle,
        public string $credential,
    ) {
    }
}
