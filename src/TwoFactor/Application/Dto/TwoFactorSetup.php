<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\TwoFactor\Application\Dto;

final readonly class TwoFactorSetup
{
    /**
     * @param string $secret for typing by hand, and for TwoFactorEnrolment::confirm()
     * @param string $provisioningUri for the QR code
     */
    public function __construct(
        #[\SensitiveParameter]
        public string $secret,
        #[\SensitiveParameter]
        public string $provisioningUri,
    ) {
    }
}
