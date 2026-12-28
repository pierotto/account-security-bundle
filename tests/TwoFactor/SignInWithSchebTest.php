<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Tests\TwoFactor;

use PHPUnit\Framework\Attributes\Group;
use Pierotto\AccountSecurity\Tests\Entity\TwoFactorMember;
use Pierotto\AccountSecurity\Tests\SignInKernel;
use Pierotto\AccountSecurity\Tests\TestKernel;
use Pierotto\AccountSecurity\Tests\TwoFactorTestCase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

#[Group('two-factor')]
final class SignInWithSchebTest extends TwoFactorTestCase
{
    protected function createKernel(): TestKernel
    {
        return new SignInKernel(['two_factor' => TestKernel::TWO_FACTOR], self::getDatabaseUrl());
    }

    public function testThePasswordAloneOpensOnlyAnAccountWithoutTwoFactor(): void
    {
        self::assertTrue($this->isInside($this->signIn($this->createMember(isEnabled: false))));
        self::assertFalse($this->isInside($this->signIn($this->createMember())));
    }

    public function testAPasskeyNeedsNoCode(): void
    {
        $browser = new KernelBrowser($this->createKernel());
        $browser->request('GET', '/passkey', ['user' => $this->createMember()->getUserIdentifier()]);

        self::assertTrue($this->isInside($browser));
    }

    public function testTheSecretDoesNotGetIntoTheSession(): void
    {
        $member = $this->createMember(['abcde23456']);

        $browser = $this->signIn($member);

        $session = \serialize($browser->getRequest()->getSession()->all());
        self::assertStringContainsString($member->getUserIdentifier(), $session);
        self::assertStringNotContainsString(self::SECRET, $session);
        self::assertStringNotContainsString('hmac:', $session);
    }

    public function testACodeFinishesTheSignInOnce(): void
    {
        self::mockTime('2027-03-01 08:00:00');
        $member = $this->createMember(['abcde23456']);
        $code = self::codeAt('2027-03-01 08:00:00');

        $browser = $this->signIn($member);
        $this->sendCode($browser, 'wrong');
        self::assertFalse($this->isInside($browser));
        $this->sendCode($browser, $code);
        self::assertTrue($this->isInside($browser));

        $browser = $this->signIn($member);
        $this->sendCode($browser, $code);
        self::assertFalse($this->isInside($browser));
        $this->sendCode($browser, 'ABCDE 23456');
        self::assertTrue($this->isInside($browser));

        $browser = $this->signIn($member);
        $this->sendCode($browser, 'abcde23456');
        self::assertFalse($this->isInside($browser));
    }

    public function testTheLimitHoldsAcrossSignIns(): void
    {
        $member = $this->createMember(['abcde23456']);
        for ($i = 0; $i < 5; ++$i) {
            $this->sendCode($this->signIn($member), 'wrong');
        }

        $browser = $this->signIn($member);
        $this->sendCode($browser, 'abcde23456');

        self::assertFalse($this->isInside($browser));
        self::assertCount(1, $this->findState($member)->backupCodeHashes ?? []);
    }

    private function signIn(TwoFactorMember $member): KernelBrowser
    {
        $browser = new KernelBrowser($this->createKernel());
        $browser->jsonRequest('POST', '/login', ['username' => $member->getUserIdentifier(), 'password' => $member->getPassword()]);

        return $browser;
    }

    private function sendCode(KernelBrowser $browser, string $code): void
    {
        $browser->request('POST', '/2fa', ['code' => $code]);
    }

    private function isInside(KernelBrowser $browser): bool
    {
        $browser->request('GET', '/private');

        return 200 === $browser->getResponse()->getStatusCode() && 'inside' === $browser->getResponse()->getContent();
    }
}
