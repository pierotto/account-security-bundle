<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Passkey\Domain\ValueObject;

use Pierotto\AccountSecurity\Passkey\Domain\Enum\PasskeyChangeType;
use Pierotto\AccountSecurity\Passkey\Domain\Model\PasskeyInterface;

final readonly class PasskeyChange
{
    /**
     * @param PasskeyInterface|null $passkey the one added, set up or removed, null for a reset
     */
    public function __construct(
        public PasskeyChangeType $type,
        public ?PasskeyInterface $passkey = null,
    ) {
    }
}
