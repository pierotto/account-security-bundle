<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\TwoFactor\Domain\AuthenticatorApp;

use Pierotto\AccountSecurity\TwoFactor\Domain\Exception\InvalidTwoFactorNameException;
use Pierotto\AccountSecurity\TwoFactor\Domain\Exception\InvalidTwoFactorSecretException;

interface AuthenticatorAppInterface
{
    public function generateSecret(): string;

    /**
     * What the QR code for the app contains.
     *
     * @throws InvalidTwoFactorNameException
     * @throws InvalidTwoFactorSecretException
     */
    public function getProvisioningUri(#[\SensitiveParameter] string $secret, string $name): string;

    /**
     * @throws InvalidTwoFactorSecretException
     *
     * @return int|null the time step the code belongs to, null when it is not valid at the time
     */
    public function findTimeStep(#[\SensitiveParameter] string $secret, #[\SensitiveParameter] string $code, \DateTimeImmutable $at): ?int;
}
