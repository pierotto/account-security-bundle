<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Tests\TwoFactor;

use OTPHP\TOTP;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Pierotto\AccountSecurity\TwoFactor\Domain\Exception\InvalidTwoFactorNameException;
use Pierotto\AccountSecurity\TwoFactor\Domain\Exception\InvalidTwoFactorSecretException;
use Pierotto\AccountSecurity\TwoFactor\Infrastructure\AuthenticatorApp\SchebAuthenticatorApp;
use Pierotto\AccountSecurity\TwoFactor\Infrastructure\AuthenticatorApp\TotpSecret;
use Scheb\TwoFactorBundle\Security\TwoFactor\Provider\Totp\TotpAuthenticator;
use Scheb\TwoFactorBundle\Security\TwoFactor\Provider\Totp\TotpFactory;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\EventDispatcher\EventDispatcher;

#[Group('two-factor')]
final class AuthenticatorAppTest extends TestCase
{
    private const string SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';

    /** Start of a time step. */
    private const int START = 1_800_000_000;

    /**
     * @param int<0, 29> $leeway
     */
    #[DataProvider('leeways')]
    public function testACodeIsAcceptedInTheSameSecondsAsByTheLibrary(int $leeway, int $firstSecond, int $lastSecond): void
    {
        $app = $this->createApp($leeway);
        $code = TOTP::create(self::SECRET)->at(self::START);
        $accepted = [];

        foreach (\range(-65, 95) as $second) {
            $at = new \DateTimeImmutable('@' . (self::START + $second));
            $library = new TotpAuthenticator(new TotpFactory(null, 'Example', [], new MockClock($at)), new EventDispatcher(), $leeway);
            $timeStep = $app->findTimeStep(self::SECRET, $code, $at);

            self::assertSame($library->checkCode(new TotpSecret(self::SECRET), $code), null !== $timeStep, "Second {$second}");
            if (null !== $timeStep) {
                self::assertSame(\intdiv(self::START, 30), $timeStep);
                $accepted[] = $second;
            }
        }

        self::assertSame(\range($firstSecond, $lastSecond), $accepted);
    }

    /**
     * @return iterable<string, array{int<0, 29>, int, int}>
     */
    public static function leeways(): iterable
    {
        yield 'none' => [0, 0, 29];
        yield '1 second' => [1, -1, 30];
        yield '10 seconds' => [10, -10, 39];
        yield 'the longest' => [29, -29, 58];
    }

    #[TestWith([' %s '])]
    #[TestWith(["\u{a0}%s"])]
    public function testSpacesInTheCodeDoNotMatter(string $format): void
    {
        $code = TOTP::create(self::SECRET)->at(self::START);
        $typed = \sprintf($format, \substr($code, 0, 3) . ' ' . \substr($code, 3));

        self::assertNotNull($this->createApp()->findTimeStep(self::SECRET, $typed, new \DateTimeImmutable('@' . self::START)));
    }

    public function testAnythingElseIsNotACode(): void
    {
        foreach (['', ' ', '0', '000000', "\xB1\x31", \str_repeat('1', 10000)] as $code) {
            self::assertNull($this->createApp()->findTimeStep(self::SECRET, $code, new \DateTimeImmutable('@' . self::START)));
        }
    }

    #[TestWith([''])]
    #[TestWith(['not base32!'])]
    public function testABrokenSecretIsNotTheUsersFault(string $secret): void
    {
        $this->expectException(InvalidTwoFactorSecretException::class);

        $this->createApp()->findTimeStep($secret, '123456', new \DateTimeImmutable('@' . self::START));
    }

    public function testANameWithAColonIsRefused(): void
    {
        $this->expectException(InvalidTwoFactorNameException::class);

        $this->createApp()->getProvisioningUri(self::SECRET, 'a:b');
    }

    public function testTheSecretGoesToTheAppWithTheNames(): void
    {
        $secret = $this->createApp()->generateSecret();

        self::assertMatchesRegularExpression('/^[A-Z2-7]{52}$/', $secret);
        self::assertNotSame($secret, $this->createApp()->generateSecret());
        self::assertSame(
            'otpauth://totp/Example%3Ajohn%40example.com?issuer=Example&secret=' . $secret,
            $this->createApp()->getProvisioningUri($secret, 'john@example.com'),
        );
    }

    /**
     * @param int<0, 29> $leeway
     */
    private function createApp(int $leeway = 1): SchebAuthenticatorApp
    {
        return new SchebAuthenticatorApp(new TotpFactory(null, 'Example', [], new MockClock()), $leeway);
    }
}
