<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Passkey\Application\Dto;

final readonly class IssuedPasskeySetupLink
{
    /**
     * @param string $link the opaque id the setup page presents
     */
    public function __construct(
        #[\SensitiveParameter]
        public string $link,
        public int $validSeconds,
    ) {
    }
}
