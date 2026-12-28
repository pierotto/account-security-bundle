<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Passkey\Application\Dto;

use Pierotto\AccountSecurity\Passkey\Domain\Model\PasskeyAccountInterface;

final readonly class PasskeySignIn
{
    public function __construct(
        public PasskeyAccountInterface $account,
        public string $passkeyId,
    ) {
    }
}
