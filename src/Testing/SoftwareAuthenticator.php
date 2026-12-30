<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Testing;

use CBOR\ByteStringObject;
use CBOR\MapObject;
use CBOR\NegativeIntegerObject;
use CBOR\TextStringObject;
use CBOR\UnsignedIntegerObject;

/**
 * A browser together with one device holding passkeys: takes the options the server sent and answers with
 * the JSON of `PublicKeyCredential.toJSON()`. The keys and signatures are real, so the server side is
 * tested without any double.
 *
 * For tests only. It is not a service, and it confirms the presence of a user who is not there: never use
 * it in the code of an application.
 */
final class SoftwareAuthenticator
{
    private const int FLAG_USER_PRESENT = 0b00000001;

    private const int FLAG_USER_VERIFIED = 0b00000100;

    private const int FLAG_BACKUP_ELIGIBLE = 0b00001000;

    private const int FLAG_BACKED_UP = 0b00010000;

    private const int FLAG_ATTESTED_CREDENTIAL = 0b01000000;

    public const int ES256 = -7;

    public const int ESP256 = -9;

    private const int COORDINATE_BYTES = 32;

    private const string P256_ORDER = 'ffffffff00000000ffffffffffffffffbce6faada7179e84f3b9cac2fc632551';

    public bool $userPresent = true;

    public bool $userVerified = true;

    /** Synced passkeys (iCloud, Google) are backup eligible and keep their counter at zero. */
    public bool $backupEligible = false;

    public bool $backedUp = false;

    public bool $countsSignatures = true;

    /** Answers with `packed` self attestation, which a browser may keep although the server asked for none. */
    public bool $selfAttestation = false;

    public int $algorithm = self::ES256;

    /** @var array<string, array{key: \OpenSSLAsymmetricKey, userHandle: string, counter: int}> */
    private array $credentials = [];

    public function __construct(
        public string $origin,
        public string $rpId,
    ) {
    }

    public function register(string $optionsJson): string
    {
        $options = self::decodeJson($optionsJson);
        $userHandle = self::text($options, 'user', 'id');

        $key = \openssl_pkey_new(['private_key_type' => \OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        if (false === $key) {
            throw new \RuntimeException('OpenSSL made no key: ' . \openssl_error_string());
        }

        $credentialId = \random_bytes(self::COORDINATE_BYTES);
        $encodedId = self::encode($credentialId);
        $this->credentials[$encodedId] = ['key' => $key, 'userHandle' => $userHandle, 'counter' => 0];

        $authenticatorData = $this->authenticatorData(self::FLAG_ATTESTED_CREDENTIAL, 0)
            . \str_repeat("\0", 16)
            . \pack('n', \strlen($credentialId))
            . $credentialId
            . $this->coseKey($key);

        $clientData = $this->clientData('webauthn.create', $options);
        $statement = MapObject::create();
        if ($this->selfAttestation) {
            $statement
                ->add(TextStringObject::create('alg'), NegativeIntegerObject::create($this->algorithm))
                ->add(TextStringObject::create('sig'), ByteStringObject::create(self::signature($key, $authenticatorData, $clientData)));
        }

        $attestationObject = MapObject::create()
            ->add(TextStringObject::create('fmt'), TextStringObject::create($this->selfAttestation ? 'packed' : 'none'))
            ->add(TextStringObject::create('attStmt'), $statement)
            ->add(TextStringObject::create('authData'), ByteStringObject::create($authenticatorData));

        return self::credentialJson($encodedId, [
            'clientDataJSON' => self::encode($clientData),
            'attestationObject' => self::encode((string) $attestationObject),
            'transports' => ['internal'],
        ]);
    }

    /**
     * Puts a passkey on the device without a registration, for example one the application stored earlier.
     *
     * @param string $credentialId base64url without padding, as the application stores it
     * @param string $privateKey the secret number of a P-256 key in hexadecimal
     * @param string $userHandle base64url without padding, as the application stores it
     * @param int $counter of the last signature
     */
    public function hold(string $credentialId, string $privateKey, string $userHandle, int $counter = 0): void
    {
        $number = \str_pad(\strtolower($privateKey), 2 * self::COORDINATE_BYTES, '0', \STR_PAD_LEFT);
        // Without the range OpenSSL would quietly make a random key.
        $isPrivateKey = 1 === \preg_match('/^[0-9a-f]{64}$/D', $number)
            && \strcmp($number, \str_repeat('0', 2 * self::COORDINATE_BYTES)) > 0
            && \strcmp($number, self::P256_ORDER) < 0;
        $key = $isPrivateKey ? \openssl_pkey_new(['ec' => ['curve_name' => 'prime256v1', 'd' => \hex2bin($number)]]) : false;
        if (false === $key) {
            throw new \InvalidArgumentException('The private key has to be the secret number of a P-256 key in hexadecimal.');
        }

        unset($this->credentials[$credentialId]);
        $this->credentials[$credentialId] = ['key' => $key, 'userHandle' => $userHandle, 'counter' => $counter];
    }

    public function sign(string $optionsJson): string
    {
        $options = self::decodeJson($optionsJson);
        $encodedId = $this->pickCredential($options);
        $credential = $this->credentials[$encodedId];
        $counter = $this->countsSignatures ? ++$this->credentials[$encodedId]['counter'] : 0;

        $clientData = $this->clientData('webauthn.get', $options);
        $authenticatorData = $this->authenticatorData(0, $counter);

        return self::credentialJson($encodedId, [
            'clientDataJSON' => self::encode($clientData),
            'authenticatorData' => self::encode($authenticatorData),
            'signature' => self::encode(self::signature($credential['key'], $authenticatorData, $clientData)),
            'userHandle' => $credential['userHandle'],
        ]);
    }

    /**
     * The last registered passkey, or the last one the server allows when it names any.
     *
     * @param array<array-key, mixed> $options
     */
    private function pickCredential(array $options): string
    {
        $allowed = $options['allowCredentials'] ?? [];
        if (!\is_array($allowed)) {
            throw new \InvalidArgumentException('The options have no list in "allowCredentials".');
        }

        $held = \array_keys($this->credentials);
        $usable = [] === $allowed ? $held : \array_filter($held, static fn (string $id): bool => \in_array($id, \array_column($allowed, 'id'), true));
        if ([] === $usable) {
            throw new \LogicException('This device holds no passkey the server would accept.');
        }

        return \array_last($usable);
    }

    /**
     * @param array<array-key, mixed> $options
     */
    private function clientData(string $type, array $options): string
    {
        return \json_encode([
            'type' => $type,
            'challenge' => self::text($options, 'challenge'),
            'origin' => $this->origin,
            'crossOrigin' => false,
        ], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES);
    }

    private function authenticatorData(int $flags, int $counter): string
    {
        $flags |= ($this->userPresent ? self::FLAG_USER_PRESENT : 0)
            | ($this->userVerified ? self::FLAG_USER_VERIFIED : 0)
            | ($this->backupEligible ? self::FLAG_BACKUP_ELIGIBLE : 0)
            | ($this->backedUp ? self::FLAG_BACKED_UP : 0);

        return \hash('sha256', $this->rpId, true) . \pack('C', $flags) . \pack('N', $counter);
    }

    private static function signature(\OpenSSLAsymmetricKey $key, string $authenticatorData, string $clientData): string
    {
        $signature = '';
        $isSigned = \openssl_sign($authenticatorData . \hash('sha256', $clientData, true), $signature, $key, \OPENSSL_ALGO_SHA256);
        if (!$isSigned || !\is_string($signature)) {
            throw new \RuntimeException('OpenSSL did not sign: ' . \openssl_error_string());
        }

        return $signature;
    }

    private function coseKey(\OpenSSLAsymmetricKey $key): string
    {
        $details = \openssl_pkey_get_details($key);
        if (!\is_array($details) || !\is_array($details['ec'] ?? null)) {
            throw new \RuntimeException('OpenSSL did not read the key: ' . \openssl_error_string());
        }

        $keyType = 2;
        $p256 = 1;

        return (string) MapObject::create()
            ->add(UnsignedIntegerObject::create(1), UnsignedIntegerObject::create($keyType))
            ->add(UnsignedIntegerObject::create(3), NegativeIntegerObject::create($this->algorithm))
            ->add(NegativeIntegerObject::create(-1), UnsignedIntegerObject::create($p256))
            ->add(NegativeIntegerObject::create(-2), self::coordinate($details['ec']['x']))
            ->add(NegativeIntegerObject::create(-3), self::coordinate($details['ec']['y']));
    }

    private static function coordinate(mixed $value): ByteStringObject
    {
        if (!\is_string($value)) {
            throw new \RuntimeException('OpenSSL returned no coordinate of the key.');
        }

        return ByteStringObject::create(\str_pad($value, self::COORDINATE_BYTES, "\0", \STR_PAD_LEFT));
    }

    /**
     * @param array<string, mixed> $response
     */
    private static function credentialJson(string $encodedId, array $response): string
    {
        return \json_encode([
            'id' => $encodedId,
            'rawId' => $encodedId,
            'type' => 'public-key',
            'authenticatorAttachment' => 'platform',
            'clientExtensionResults' => new \stdClass(),
            'response' => $response,
        ], \JSON_THROW_ON_ERROR);
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function decodeJson(string $json): array
    {
        $decoded = \json_decode($json, true);
        if (!\is_array($decoded)) {
            throw new \InvalidArgumentException('The options are not a JSON object.');
        }

        return $decoded;
    }

    /**
     * @param array<array-key, mixed> $options
     */
    private static function text(array $options, string ...$path): string
    {
        $value = $options;
        foreach ($path as $key) {
            $value = \is_array($value) ? $value[$key] ?? null : null;
        }

        if (!\is_string($value)) {
            throw new \InvalidArgumentException(\sprintf('The options have no text in "%s".', \implode('.', $path)));
        }

        return $value;
    }

    private static function encode(string $bytes): string
    {
        return \sodium_bin2base64($bytes, \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
    }
}
