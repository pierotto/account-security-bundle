<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Passkey\Domain\ValueObject;

/**
 * What a device shows for a passkey. The meaning is that of PasskeyAccountInterface.
 */
final readonly class PasskeyNames
{
    public function __construct(
        public string $userName,
        public string $displayName,
    ) {
    }
}
