<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Passkey\Application\Dto;

final readonly class PasskeyAnswer
{
    /**
     * @param string $credential JSON.stringify() of the PublicKeyCredential
     */
    public function __construct(
        #[\SensitiveParameter]
        public string $ticket,
        public string $credential,
    ) {
    }
}
