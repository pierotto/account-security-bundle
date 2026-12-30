<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Tests\Passkey\Infrastructure;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Pierotto\AccountSecurity\Passkey\Application\Resolver\PasskeyAccountResolver;
use Pierotto\AccountSecurity\Passkey\Application\Resolver\PasskeyNamesResolver;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\InvalidOriginException;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\InvalidPasskeyResponseException;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\UnreadablePasskeyDataException;
use Pierotto\AccountSecurity\Passkey\Domain\Model\PasskeyInterface;
use Pierotto\AccountSecurity\Passkey\Domain\Provider\PasskeyNamesProviderInterface;
use Pierotto\AccountSecurity\Passkey\Domain\ValueObject\PasskeyCredential;
use Pierotto\AccountSecurity\Passkey\Domain\ValueObject\PasskeyNames;
use Pierotto\AccountSecurity\Passkey\Infrastructure\Orm\Entity\Passkey;
use Pierotto\AccountSecurity\Passkey\Infrastructure\WebAuthn\PasskeyCeremony;
use Pierotto\AccountSecurity\Tests\Double\Administrator;
use Pierotto\AccountSecurity\Tests\Double\Json;
use Pierotto\AccountSecurity\Tests\Double\SoftwareAuthenticator;

final class PasskeyCeremonyTest extends TestCase
{
    private string $origin = 'https://www.example.com';

    private string $rpId = 'example.com';

    private PasskeyCeremony $ceremony;

    private Administrator $account;

    protected function setUp(): void
    {
        $this->ceremony = new PasskeyCeremony($this->origin);
        $this->account = new Administrator('1');
    }

    #[TestWith([SoftwareAuthenticator::ES256])]
    #[TestWith([SoftwareAuthenticator::ESP256])]
    public function testRegisteredPasskeyIsVerifiedAndCounterMoves(int $algorithm): void
    {
        $device = $this->device();
        $device->algorithm = $algorithm;
        $passkey = $this->registered($device);
        self::assertSame(0, $this->counterOf($passkey));

        $options = $this->ceremony->assertionOptions();
        $response = $device->sign($options);

        self::assertSame($passkey->getCredentialId(), $this->ceremony->credentialIdOf($response));
        $this->verify($options, $response, $passkey);
        self::assertSame(1, $this->counterOf($passkey));

        $options = $this->ceremony->assertionOptions();
        $this->verify($options, $device->sign($options), $passkey);
        self::assertSame(2, $this->counterOf($passkey));
    }

    /**
     * The fixture was made with version 5.3 of the library. When this fails, people cannot sign in anymore.
     */
    public function testAPasskeyStoredEarlierStaysValid(): void
    {
        $stored = \file_get_contents(\dirname(__DIR__, 2) . '/Fixture/stored_passkey.json');
        self::assertIsString($stored);
        $passkey = new Passkey($this->account->getAccountId(), 'Phone', new PasskeyCredential(
            Json::text($stored, 'credentialId'),
            Json::text($stored, 'userHandle'),
            Json::text($stored, 'credential'),
        ));

        $this->verify(Json::text($stored, 'options'), Json::text($stored, 'response'), $passkey);

        self::assertSame(1, $this->counterOf($passkey));
    }

    public function testConfirmationAllowsOnlyGivenPasskeys(): void
    {
        $device = $this->device();
        $passkey = $this->registered($device);
        $other = $this->registered($device, [$passkey]);

        $options = $this->ceremony->assertionOptions([$passkey]);

        self::assertSame([$passkey->getCredentialId()], Json::column($options, 'allowCredentials', 'id'));
        $this->verify($options, $device->sign($options), $passkey);

        $response = $device->sign(Json::with($options, ['allowCredentials' => []]));
        $this->assertRefused('The credential ID is not allowed.', fn () => $this->verify($options, $response, $other));
    }

    public function testRegistrationOptions(): void
    {
        $passkey = $this->registered($this->device());

        $options = $this->ceremony->registrationOptions($this->account, [$passkey]);

        self::assertSame('required', Json::get($options, 'authenticatorSelection', 'residentKey'));
        self::assertTrue(Json::get($options, 'authenticatorSelection', 'requireResidentKey'));
        self::assertSame('required', Json::get($options, 'authenticatorSelection', 'userVerification'));
        self::assertSame('none', Json::get($options, 'attestation'));
        self::assertSame($this->rpId, Json::get($options, 'rp', 'id'));
        self::assertSame([$passkey->getCredentialId()], Json::column($options, 'excludeCredentials', 'id'));
        self::assertSame('1', Json::get($options, 'user', 'name'));
        self::assertSame('Administrator', Json::get($options, 'user', 'displayName'));
        self::assertSame(300000, Json::get($options, 'timeout'));
        self::assertSame([-7, -257], Json::column($options, 'pubKeyCredParams', 'alg'));
    }

    #[TestWith([''])]
    #[TestWith(['žluťoučký kůň <b>" příliš dlouhé jméno, které má víc než 64 bajtů, jež zařízení uloží'])]
    public function testNamesAreSentAsTheyAre(string $name): void
    {
        $provider = self::createStub(PasskeyNamesProviderInterface::class);
        $provider->method('group')->willReturn('administrator');
        $provider->method('namesOf')->willReturn(new PasskeyNames($name, $name));
        $this->ceremony = new PasskeyCeremony($this->origin, passkeyNamesResolver: new PasskeyNamesResolver(new PasskeyAccountResolver([$provider])));

        $options = $this->ceremony->registrationOptions($this->account, []);

        self::assertSame($name, Json::get($options, 'user', 'name'));
        self::assertSame($name, Json::get($options, 'user', 'displayName'));
        self::assertNotSame('', $this->ceremony->register($options, $this->device()->register($options))->credentialId);
    }

    #[TestWith(['https://www.example.com', null, 'example.com', 'https://example.com'])]
    #[TestWith(['https://example.com', null, 'example.com', 'https://www.example.com'])]
    #[TestWith(['https://app.example.com/', 'example.com', 'example.com', 'https://example.com'])]
    #[TestWith(['http://localhost:8080', null, 'localhost', 'http://localhost'])]
    public function testEveryPasskeyIsBoundToTheDomainButOnlyTheExactOriginAnswers(string $origin, ?string $rpId, string $expectedRpId, string $otherOrigin): void
    {
        $this->ceremony = new PasskeyCeremony($origin, $rpId);
        $device = new SoftwareAuthenticator(\rtrim($origin, '/'), $expectedRpId);

        $passkey = $this->registered($device);
        $options = $this->ceremony->assertionOptions();
        $this->verify($options, $device->sign($options), $passkey);

        self::assertSame($expectedRpId, Json::get($options, 'rpId'));

        $device->origin = $otherOrigin;
        $this->assertRefused('Invalid origin.', fn () => $this->verify($options, $device->sign($options), $passkey));
    }

    #[TestWith(['', null])]
    #[TestWith(['www.example.com', null])]
    #[TestWith(['https://example.com', 'other.com'])]
    #[TestWith(['https://badexample.com', 'example.com'])]
    public function testRefusesAnOriginOutsideTheRelyingParty(string $origin, ?string $rpId): void
    {
        $this->expectException(InvalidOriginException::class);

        new PasskeyCeremony($origin, $rpId);
    }

    public function testSelfAttestationIsAcceptedOnlyWithValidSignature(): void
    {
        $device = $this->device();
        $device->selfAttestation = true;

        $passkey = $this->registered($device);
        $assertion = $this->ceremony->assertionOptions();
        $this->verify($assertion, $device->sign($assertion), $passkey);

        $options = $this->ceremony->registrationOptions($this->account, []);
        $response = $device->register($options);
        $clientData = Json::with($this->decode(Json::text($response, 'response', 'clientDataJSON')), ['added' => true]);
        $response = Json::with($response, ['clientDataJSON' => $this->encode($clientData)], 'response');

        $this->assertRefused('Invalid attestation statement.', fn () => $this->ceremony->register($options, $response));
    }

    public function testCounterStayingAtZeroIsAccepted(): void
    {
        $device = $this->device();
        $device->countsSignatures = false;
        $passkey = $this->registered($device);

        $first = $this->ceremony->assertionOptions();
        $this->verify($first, $device->sign($first), $passkey);
        $second = $this->ceremony->assertionOptions();
        $this->verify($second, $device->sign($second), $passkey);

        self::assertSame(0, $this->counterOf($passkey));
    }

    public function testBackupStateMayChangeButEligibilityMayNot(): void
    {
        $device = $this->device();
        $device->backupEligible = true;
        $passkey = $this->registered($device);
        self::assertFalse(Json::get($passkey->getCredential(), 'backupStatus'));

        $device->backedUp = true;
        $options = $this->ceremony->assertionOptions();
        $this->verify($options, $device->sign($options), $passkey);
        self::assertTrue(Json::get($passkey->getCredential(), 'backupStatus'));

        $device->backupEligible = false;
        $device->backedUp = false;
        $this->assertRefused(
            'The backup eligibility flag does not match',
            fn () => $this->verify($options, $device->sign($options), $passkey),
        );
    }

    public function testAssertionOptions(): void
    {
        $options = $this->ceremony->assertionOptions();

        self::assertSame('required', Json::get($options, 'userVerification'));
        self::assertSame($this->rpId, Json::get($options, 'rpId'));
        self::assertSame([], Json::get($options, 'allowCredentials'));
        self::assertSame(300000, Json::get($options, 'timeout'));
        self::assertSame(32, \strlen($this->decode(Json::text($options, 'challenge'))));
        self::assertNotSame(Json::get($options, 'challenge'), Json::get($this->ceremony->assertionOptions(), 'challenge'));
    }

    public function testUserHandleIsRandomAndSharedByTheAccount(): void
    {
        $device = $this->device();

        $options = $this->ceremony->registrationOptions($this->account, []);
        $first = $this->accept($options, $device->register($options));
        $second = $this->registered($device, [$first]);

        self::assertSame(32, \strlen($this->decode($first->getUserHandle())));
        self::assertSame(Json::get($options, 'user', 'id'), $first->getUserHandle());
        self::assertSame($first->getUserHandle(), $second->getUserHandle());
        self::assertNotSame($first->getCredentialId(), $second->getCredentialId());
        self::assertNotSame(
            Json::get($this->ceremony->registrationOptions($this->account, []), 'user', 'id'),
            Json::get($this->ceremony->registrationOptions($this->account, []), 'user', 'id'),
        );
    }

    public function testRegistrationIsRefused(): void
    {
        $options = $this->ceremony->registrationOptions($this->account, []);
        $register = fn (string $response): \Closure => fn () => $this->ceremony->register($options, $response);

        $foreign = $this->device();
        $foreign->origin = 'https://evil.example';
        $this->assertRefused('Invalid origin. Not in the list of allowed origins.', $register($foreign->register($options)));

        $subdomain = $this->device();
        $subdomain->origin = \str_replace('://', '://evil.', $this->origin);
        $this->assertRefused('Invalid origin. Subdomains are not allowed.', $register($subdomain->register($options)));

        $unverified = $this->device();
        $unverified->userVerified = false;
        $this->assertRefused('User authentication required.', $register($unverified->register($options)));

        $absent = $this->device();
        $absent->userPresent = false;
        $this->assertRefused('User was not present', $register($absent->register($options)));

        $this->assertRefused('Invalid challenge.', $register($this->device()->register($this->ceremony->registrationOptions($this->account, []))));
        $this->assertRefused('rpId hash mismatch.', $register(new SoftwareAuthenticator($this->origin, 'evil.example')->register($options)));
        $this->assertRefused('The response is not a registration.', $register($this->signedByNewDevice()));
    }

    public function testVerificationIsRefused(): void
    {
        $device = $this->device();
        $passkey = $this->registered($device);
        $stored = $passkey->getCredential();
        $options = $this->ceremony->assertionOptions();
        $verify = fn (string $response): \Closure => fn () => $this->verify($options, $response, $passkey);

        $device->origin = 'https://evil.example';
        $this->assertRefused('Invalid origin. Not in the list of allowed origins.', $verify($device->sign($options)));
        $device->origin = \str_replace('://', '://evil.', $this->origin);
        $this->assertRefused('Invalid origin. Subdomains are not allowed.', $verify($device->sign($options)));
        $device->origin = $this->origin;

        $device->rpId = 'evil.example';
        $this->assertRefused('rpId hash mismatch.', $verify($device->sign($options)));
        $device->rpId = $this->rpId;

        $device->userPresent = false;
        $this->assertRefused('User was not present', $verify($device->sign($options)));
        $device->userPresent = true;

        $device->userVerified = false;
        $this->assertRefused('User authentication required.', $verify($device->sign($options)));
        $device->userVerified = true;

        $this->assertRefused('Invalid challenge.', $verify($device->sign($this->ceremony->assertionOptions())));
        $this->assertRefused(
            'The response is not a sign-in.',
            $verify($this->device()->register($this->ceremony->registrationOptions($this->account, []))),
        );

        self::assertSame($stored, $passkey->getCredential());
        $this->verify($options, $device->sign($options), $passkey);
    }

    public function testSignatureByAnotherKeyIsRefused(): void
    {
        $passkey = $this->registered($this->device());
        $attacker = $this->device();
        $this->registered($attacker, [$passkey]);

        $options = $this->ceremony->assertionOptions();
        $response = $attacker->sign($options);
        $this->assertRefused('The response belongs to another passkey.', fn () => $this->verify($options, $response, $passkey));

        $forged = Json::with($response, ['id' => $passkey->getCredentialId(), 'rawId' => $passkey->getCredentialId()]);
        $this->assertRefused('Invalid signature.', fn () => $this->verify($options, $forged, $passkey));
    }

    public function testForeignOrMissingUserHandleIsRefused(): void
    {
        $device = $this->device();
        $passkey = $this->registered($device);
        $options = $this->ceremony->assertionOptions();
        $response = $device->sign($options);

        foreach ([null, \str_repeat('A', 43)] as $userHandle) {
            $changed = Json::with($response, ['userHandle' => $userHandle], 'response');
            $this->assertRefused('Invalid user handle', fn () => $this->verify($options, $changed, $passkey));
        }
    }

    public function testStaleCounterIsRefused(): void
    {
        $device = $this->device();
        $passkey = $this->registered($device);
        $options = $this->ceremony->assertionOptions();
        $older = $device->sign($options);
        $newer = $device->sign($options);

        $this->verify($options, $newer, $passkey);

        $this->assertRefused('Invalid counter.', fn () => $this->verify($options, $older, $passkey));
        self::assertSame(2, $this->counterOf($passkey));
    }

    /**
     * @return iterable<string, array{0: \Closure(string): string, 1?: string}>
     */
    public static function damages(): iterable
    {
        yield 'scalar' => [static fn (): string => '5'];
        yield 'null' => [static fn (): string => 'null'];
        yield 'empty object' => [static fn (): string => '{}'];
        yield 'list' => [static fn (): string => '[[]]'];
        yield 'response missing' => [static fn (string $credential): string => Json::with($credential, ['response' => null])];
        yield 'response as string' => [static fn (string $credential): string => Json::with($credential, ['response' => 'x'])];
        yield 'response empty' => [static fn (string $credential): string => Json::with($credential, ['response' => []])];
        yield 'id as array' => [static fn (string $credential): string => Json::with($credential, ['id' => []])];
        yield 'id outside base64url' => [static fn (string $credential): string => Json::with($credential, ['id' => '%%%', 'rawId' => '%%%'])];
        yield 'id and rawId differ' => [static fn (string $credential): string => Json::with($credential, ['rawId' => 'AAAA'])];
        yield 'other type' => [static fn (string $credential): string => Json::with($credential, ['type' => 'password'])];

        foreach (['clientDataJSON', 'attestationObject', 'authenticatorData', 'signature', 'userHandle', 'transports'] as $field) {
            foreach ([
                'array' => ['x' => []],
                'number' => 7,
                'empty' => '',
                'not base64' => '%%%',
                'noise' => 'AAAA',
                'truncated cbor' => 'o2NmbXRkbm9uZQ',
                'huge cbor string' => 'W3________',
                'JSON scalar' => 'NQ',
                'JSON with wrong types' => \sodium_bin2base64('{"type":[],"challenge":{},"origin":1}', \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING),
                'JSON with a wrong top origin' => \sodium_bin2base64('{"type":"webauthn.get","challenge":"AAAA","origin":"x","topOrigin":[]}', \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING),
            ] as $name => $value) {
                yield $field . ': ' . $name => [
                    static fn (string $credential): string => Json::with($credential, [$field => $value], 'response'),
                    $field,
                ];
            }
        }
    }

    /**
     * A damaged response ends in our exception, never in one of the library or of PHP. It may pass only
     * when the step does not read the damaged field.
     *
     * @param \Closure(string): string $damage
     */
    #[DataProvider('damages')]
    public function testDamagedResponseIsRefused(\Closure $damage, ?string $field = null): void
    {
        $device = $this->device();
        $passkey = $this->registered($device);

        $registration = $this->ceremony->registrationOptions($this->account, [$passkey]);
        $damagedRegistration = $damage($device->register($registration));
        $register = fn () => $this->ceremony->register($registration, $damagedRegistration);
        \in_array($field, [null, 'clientDataJSON', 'attestationObject'], true)
            ? $this->assertRefused('', $register)
            : $this->assertNothingElseThrown($register);

        $assertion = $this->ceremony->assertionOptions();
        $damaged = $damage($device->sign($assertion));
        $verify = fn () => $this->verify($assertion, $damaged, $passkey);
        \in_array($field, [null, 'clientDataJSON', 'authenticatorData', 'signature', 'userHandle'], true)
            ? $this->assertRefused('', $verify)
            : $this->assertNothingElseThrown($verify);

        $credentialIdOf = fn () => $this->ceremony->credentialIdOf($damaged);
        null === $field ? $this->assertRefused('', $credentialIdOf) : $this->assertNothingElseThrown($credentialIdOf);
    }

    #[TestWith(['clientDataJSON'])]
    #[TestWith(['authenticatorData'])]
    #[TestWith(['signature'])]
    #[TestWith(['userHandle'])]
    public function testOneFlippedBitIsRefused(string $field): void
    {
        $device = $this->device();
        $passkey = $this->registered($device);
        $options = $this->ceremony->assertionOptions();
        $response = $device->sign($options);

        $bytes = $this->decode(Json::text($response, 'response', $field));
        $changed = Json::with($response, [$field => $this->encode(\substr($bytes, 0, -1) . ($bytes[-1] ^ "\x01"))], 'response');

        $this->assertRefused('', fn () => $this->verify($options, $changed, $passkey));
    }

    public function testOnlyTextTransportsAreStored(): void
    {
        $options = $this->ceremony->registrationOptions($this->account, []);
        $response = Json::with($this->device()->register($options), ['transports' => [['x'], 'hybrid', 5, 'internal']], 'response');

        $passkey = $this->accept($options, $response);

        $excluded = $this->ceremony->registrationOptions($this->account, [$passkey]);
        self::assertSame(['hybrid', 'internal'], Json::get($excluded, 'excludeCredentials', 0, 'transports'));
    }

    public function testMalformedJsonIsRefused(): void
    {
        $passkey = $this->registered($this->device());
        $registration = $this->ceremony->registrationOptions($this->account, []);
        $assertion = $this->ceremony->assertionOptions();

        foreach (['', '{', "\xB1\x31", \str_repeat('[', 2000)] as $garbage) {
            $this->assertRefused('', fn () => $this->ceremony->register($registration, $garbage));
            $this->assertRefused('', fn () => $this->verify($assertion, $garbage, $passkey));
            $this->assertRefused('', fn () => $this->ceremony->credentialIdOf($garbage));
        }
    }

    public function testUnreadableStoredDataIsNotTheUsersFault(): void
    {
        $device = $this->device();
        $passkey = $this->registered($device);
        $registration = $this->ceremony->registrationOptions($this->account, []);
        $registrationResponse = $device->register($registration);
        $assertion = $this->ceremony->assertionOptions();
        $assertionResponse = $device->sign($assertion);

        foreach (['', '{}', '[]', '5', $assertion] as $broken) {
            $this->assertUnreadable(fn () => $this->ceremony->register($broken, $registrationResponse));
        }
        foreach (['', '{}', '[]', '5', $registration] as $broken) {
            $this->assertUnreadable(fn () => $this->verify($broken, $assertionResponse, $passkey));
        }

        foreach (['', '{}', '5'] as $broken) {
            $passkey->recordUse($broken, new \DateTimeImmutable('2027-01-01'));
            $this->assertUnreadable(fn () => $this->ceremony->registrationOptions($this->account, [$passkey]));
            $this->assertUnreadable(fn () => $this->ceremony->assertionOptions([$passkey]));
            $this->assertUnreadable(fn () => $this->verify($assertion, $assertionResponse, $passkey));
        }
    }

    private function device(): SoftwareAuthenticator
    {
        return new SoftwareAuthenticator($this->origin, $this->rpId);
    }

    /**
     * @param list<PasskeyInterface> $existing
     */
    private function registered(SoftwareAuthenticator $device, array $existing = []): Passkey
    {
        $options = $this->ceremony->registrationOptions($this->account, $existing);

        return $this->accept($options, $device->register($options));
    }

    private function accept(string $options, string $response): Passkey
    {
        return new Passkey($this->account->getAccountId(), 'Phone', $this->ceremony->register($options, $response));
    }

    private function verify(string $options, string $response, PasskeyInterface $passkey): void
    {
        $passkey->recordUse($this->ceremony->verify($options, $response, $passkey), new \DateTimeImmutable('2027-01-01'));
    }

    private function signedByNewDevice(): string
    {
        $device = $this->device();
        $this->registered($device);

        return $device->sign($this->ceremony->assertionOptions());
    }

    private function counterOf(PasskeyInterface $passkey): mixed
    {
        return Json::get($passkey->getCredential(), 'counter');
    }

    private function decode(string $value): string
    {
        return \sodium_base642bin($value, \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
    }

    private function encode(string $value): string
    {
        return \sodium_bin2base64($value, \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
    }

    private function assertRefused(string $reason, \Closure $step): void
    {
        try {
            $step();
        } catch (InvalidPasskeyResponseException $exception) {
            self::assertNotNull($exception->getPrevious());
            self::assertStringContainsString($reason, $exception->getPrevious()->getMessage());

            return;
        }

        self::fail('The response was accepted.');
    }

    private function assertUnreadable(\Closure $step): void
    {
        try {
            $step();
        } catch (UnreadablePasskeyDataException $exception) {
            self::assertNotNull($exception->getPrevious());

            return;
        }

        self::fail('The broken data was accepted.');
    }

    private function assertNothingElseThrown(\Closure $step): void
    {
        try {
            $step();
        } catch (InvalidPasskeyResponseException $exception) {
            self::assertNotNull($exception->getPrevious());
        }
    }
}
