<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\TwoFactor\Infrastructure\AuthenticatorApp;

use Scheb\TwoFactorBundle\Model\Totp\TotpConfiguration;
use Scheb\TwoFactorBundle\Model\Totp\TotpConfigurationInterface;
use Scheb\TwoFactorBundle\Model\Totp\TwoFactorInterface;

/**
 * The library takes a secret only from a user.
 */
final readonly class TotpSecret implements TwoFactorInterface
{
    private const int PERIOD_SECONDS = 30;

    private const int DIGITS = 6;

    public function __construct(
        #[\SensitiveParameter]
        private string $secret,
        private string $name = '',
    ) {
    }

    public function isTotpAuthenticationEnabled(): bool
    {
        return true;
    }

    public function getTotpAuthenticationUsername(): string
    {
        return $this->name;
    }

    public function getTotpAuthenticationConfiguration(): TotpConfigurationInterface
    {
        return new TotpConfiguration($this->secret, TotpConfiguration::ALGORITHM_SHA1, self::PERIOD_SECONDS, self::DIGITS);
    }
}
