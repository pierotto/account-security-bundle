<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Passkey\Application\Dto;

final readonly class NewPasskey
{
    /**
     * @param string $credential JSON.stringify() of the PublicKeyCredential
     * @param string $name at most PasskeyInterface::NAME_MAX_LENGTH characters
     */
    public function __construct(
        #[\SensitiveParameter]
        public string $ticket,
        public string $credential,
        public string $name,
    ) {
    }
}
