<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\TwoFactor\Infrastructure\AuthenticatorApp;

use OTPHP\Exception\InvalidLabelException;
use OTPHP\TOTPInterface;
use ParagonIE\ConstantTime\Base32;
use Pierotto\AccountSecurity\TwoFactor\Domain\AuthenticatorApp\AuthenticatorAppInterface;
use Pierotto\AccountSecurity\TwoFactor\Domain\Exception\InvalidTwoFactorNameException;
use Pierotto\AccountSecurity\TwoFactor\Domain\Exception\InvalidTwoFactorSecretException;
use Scheb\TwoFactorBundle\Security\TwoFactor\Provider\Totp\TotpFactory;

final readonly class SchebAuthenticatorApp implements AuthenticatorAppInterface
{
    private const int SECRET_BYTES = 32;

    /**
     * @param int<0, 29> $leewaySeconds
     */
    public function __construct(
        private TotpFactory $totpFactory,
        private int $leewaySeconds,
    ) {
    }

    public function generateSecret(): string
    {
        return Base32::encodeUpperUnpadded(\random_bytes(self::SECRET_BYTES));
    }

    public function getProvisioningUri(#[\SensitiveParameter] string $secret, string $name): string
    {
        try {
            return $this->createTotp($secret, $name)->getProvisioningUri();
        } catch (InvalidLabelException $e) {
            throw new InvalidTwoFactorNameException($e);
        }
    }

    /**
     * Compares the same three moments as the library, whose verify() does not tell which one matched.
     */
    public function findTimeStep(#[\SensitiveParameter] string $secret, #[\SensitiveParameter] string $code, \DateTimeImmutable $at): ?int
    {
        $code = (string) \preg_replace('/\s+/u', '', $code);
        $now = $at->getTimestamp();
        $totp = $this->createTotp($secret);

        foreach ([$now - $this->leewaySeconds, $now, $now + $this->leewaySeconds] as $timestamp) {
            if (\hash_equals($this->generateCode($totp, $timestamp), $code)) {
                return \intdiv($timestamp, $totp->getPeriod());
            }
        }

        return null;
    }

    /**
     * @throws InvalidTwoFactorSecretException
     */
    private function generateCode(TOTPInterface $totp, int $timestamp): string
    {
        \assert($timestamp >= 0);

        try {
            return $totp->at($timestamp);
        } catch (\RuntimeException|\InvalidArgumentException $e) {
            throw new InvalidTwoFactorSecretException($e);
        }
    }

    /**
     * @throws InvalidTwoFactorSecretException
     */
    private function createTotp(#[\SensitiveParameter] string $secret, string $name = ''): TOTPInterface
    {
        if ('' === $secret) {
            throw new InvalidTwoFactorSecretException();
        }

        return $this->totpFactory->createTotpForUser(new TotpSecret($secret, $name));
    }
}
