<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Tests\Testing;

use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Pierotto\AccountSecurity\AccountSecurityBundle;
use Pierotto\AccountSecurity\Passkey\Domain\ValueObject\PasskeyCredential;
use Pierotto\AccountSecurity\Passkey\Infrastructure\Orm\Entity\Passkey;
use Pierotto\AccountSecurity\Passkey\Infrastructure\WebAuthn\PasskeyCeremony;
use Pierotto\AccountSecurity\Testing\SoftwareAuthenticator;
use Pierotto\AccountSecurity\Tests\Double\Administrator;
use Pierotto\AccountSecurity\Tests\Double\Json;
use Pierotto\AccountSecurity\Tests\TestKernel;
use Symfony\Component\DependencyInjection\ContainerBuilder;

final class SoftwareAuthenticatorTest extends TestCase
{
    private const string ORIGIN = 'https://www.example.com';

    private const string RP_ID = 'example.com';

    /** The key of the examples in RFC 6979, A.2.5. */
    private const string PRIVATE_KEY = 'C9AFA9D845BA75166B5C215767B1D6934E50C3DB36E89B127B8A622B120F6721';

    private const string PUBLIC_X = '60FED4BA255A9D31C961EB74C6356D68C049B8923B61FA6CE669622E60F29FB6';

    private const string PUBLIC_Y = '7903FE1008B8BC99A41AE9E95628BC64F2F1B20C2D7E9F5177A3C294D4462299';

    /** The public key of the private key 1. */
    private const string BASE_POINT_X = '6B17D1F2E12C4247F8BCE6E563A440F277037D812DEB33A0F4A13945D898C296';

    private const string BASE_POINT_Y = '4FE342E2FE1A7F9B8EE7EB4A7C0F9E162BCE33576B315ECECBB6406837BF51F5';

    private const string CURVE_ORDER = 'FFFFFFFF00000000FFFFFFFFFFFFFFFFBCE6FAADA7179E84F3B9CAC2FC632551';

    public function testAHeldPasskeySignsWithoutARegistration(): void
    {
        $ceremony = new PasskeyCeremony(self::ORIGIN);
        $passkey = $this->storedPasskey($ceremony);
        $device = $this->device();
        $device->hold($passkey->getCredentialId(), self::PRIVATE_KEY, $passkey->getUserHandle(), 5);

        $options = $ceremony->assertionOptions([$passkey]);
        $record = $ceremony->verify($options, $device->sign($options), $passkey);

        self::assertSame(6, Json::get($record, 'counter'));
    }

    public function testAHeldSyncedPasskeyKeepsItsCounterAtZero(): void
    {
        $ceremony = new PasskeyCeremony(self::ORIGIN);
        $passkey = $this->storedPasskey($ceremony);
        $device = $this->device();
        $device->countsSignatures = false;
        $device->hold($passkey->getCredentialId(), self::PRIVATE_KEY, $passkey->getUserHandle());

        $options = $ceremony->assertionOptions();
        $record = $ceremony->verify($options, $device->sign($options), $passkey);

        self::assertSame(0, Json::get($record, 'counter'));
    }

    /**
     * OpenSSL exports the number without its leading zeros.
     */
    public function testAShortPrivateKeyIsTheSameNumber(): void
    {
        $ceremony = new PasskeyCeremony(self::ORIGIN);
        $passkey = $this->storedPasskey($ceremony, self::BASE_POINT_X, self::BASE_POINT_Y);
        $device = $this->device();
        $device->hold($passkey->getCredentialId(), '1', $passkey->getUserHandle());

        $options = $ceremony->assertionOptions();

        self::assertSame(1, Json::get($ceremony->verify($options, $device->sign($options), $passkey), 'counter'));
    }

    public function testAPasskeyHeldAgainBecomesTheLastOne(): void
    {
        $device = $this->device();
        $device->hold('AAAA', self::PRIVATE_KEY, 'EEEE');
        $device->hold('BBBB', self::PRIVATE_KEY, 'EEEE');
        $device->hold('AAAA', self::PRIVATE_KEY, 'EEEE');

        self::assertSame('AAAA', Json::get($device->sign('{"challenge": "CCCC"}'), 'id'));
    }

    #[TestWith([''])]
    #[TestWith(['not hexadecimal'])]
    #[TestWith([self::PRIVATE_KEY . '00'])]
    #[TestWith(['0'])]
    #[TestWith([self::CURVE_ORDER])]
    public function testRefusesAnUnreadablePrivateKey(string $privateKey): void
    {
        $this->expectExceptionObject(new \InvalidArgumentException('The private key has to be the secret number of a P-256 key in hexadecimal.'));

        $this->device()->hold('AAAA', $privateKey, 'BBBB');
    }

    /**
     * A test that sends an error of the application to the device should learn what went wrong.
     */
    #[TestWith(['{"title": "Forbidden"}', 'The options have no text in "challenge".'])]
    #[TestWith(['5', 'The options are not a JSON object.'])]
    #[TestWith(['{', 'The options are not a JSON object.'])]
    public function testRefusesWhatIsNotOptions(string $options, string $message): void
    {
        $device = $this->device();
        $device->hold('AAAA', self::PRIVATE_KEY, 'BBBB');
        $this->expectExceptionObject(new \InvalidArgumentException($message));

        $device->sign($options);
    }

    public function testRefusesOptionsOfASignInWhenItRegisters(): void
    {
        $this->expectExceptionObject(new \InvalidArgumentException('The options have no text in "user.id".'));

        $this->device()->register(new PasskeyCeremony(self::ORIGIN)->assertionOptions());
    }

    public function testRefusesToSignWithoutAPasskeyTheServerAllows(): void
    {
        $device = $this->device();
        $device->hold('AAAA', self::PRIVATE_KEY, 'BBBB');
        $this->expectExceptionObject(new \LogicException('This device holds no passkey the server would accept.'));

        $device->sign('{"challenge": "CCCC", "allowCredentials": [{"type": "public-key", "id": "DDDD"}]}');
    }

    public function testItIsNotAService(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.environment', 'prod');
        $container->setParameter('kernel.build_dir', \sys_get_temp_dir());
        $extension = new AccountSecurityBundle()->getContainerExtension();
        self::assertNotNull($extension);
        $extension->load([['passkey' => TestKernel::PASSKEY]], $container);

        self::assertTrue($container->hasDefinition(PasskeyCeremony::class));
        foreach ($container->getDefinitions() as $id => $definition) {
            self::assertStringNotContainsString('\Testing\\', $id . ' ' . $definition->getClass());
        }
    }

    private function device(): SoftwareAuthenticator
    {
        return new SoftwareAuthenticator(self::ORIGIN, self::RP_ID);
    }

    /**
     * A passkey whose private key the test knows, which no registration gives away.
     */
    private function storedPasskey(PasskeyCeremony $ceremony, string $x = self::PUBLIC_X, string $y = self::PUBLIC_Y): Passkey
    {
        $account = new Administrator('1');
        $options = $ceremony->registrationOptions($account, []);
        $registered = $ceremony->register($options, $this->device()->register($options));
        $publicKey = (string) \hex2bin('A5010203262001215820' . $x . '225820' . $y);

        return new Passkey($account->getAccountId(), 'Phone', new PasskeyCredential(
            $registered->credentialId,
            $registered->userHandle,
            Json::with($registered->credential, ['credentialPublicKey' => \sodium_bin2base64($publicKey, \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING)]),
        ));
    }
}
