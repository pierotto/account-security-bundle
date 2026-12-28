<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Passkey\Domain\ValueObject;

/**
 * Either the passkey that gave the confirmation, or the proof the application issued it for.
 */
final readonly class Confirmation
{
    public function __construct(
        public ?string $passkeyId,
        public ?string $proof,
    ) {
    }
}
