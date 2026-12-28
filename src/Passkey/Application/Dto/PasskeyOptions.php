<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Passkey\Application\Dto;

final readonly class PasskeyOptions
{
    /**
     * @param string $ticket presented with the browser's answer
     * @param string $options JSON for navigator.credentials
     */
    public function __construct(
        public string $ticket,
        public string $options,
    ) {
    }
}
