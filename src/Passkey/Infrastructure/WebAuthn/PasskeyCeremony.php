<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Passkey\Infrastructure\WebAuthn;

use Cose\Algorithm\Manager;
use Cose\Algorithm\Signature\ECDSA\ES256;
use Cose\Algorithm\Signature\FullySpecified\ESP256;
use Cose\Algorithm\Signature\RSA\RS256;
use Cose\Algorithms;
use Pierotto\AccountSecurity\Passkey\Application\Challenge\PasskeyChallenges;
use Pierotto\AccountSecurity\Passkey\Application\Resolver\PasskeyAccountResolver;
use Pierotto\AccountSecurity\Passkey\Application\Resolver\PasskeyNamesResolver;
use Pierotto\AccountSecurity\Passkey\Domain\Ceremony\PasskeyCeremonyInterface;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\InvalidOriginException;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\InvalidPasskeyResponseException;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\UnreadablePasskeyDataException;
use Pierotto\AccountSecurity\Passkey\Domain\Model\PasskeyAccountInterface;
use Pierotto\AccountSecurity\Passkey\Domain\Model\PasskeyInterface;
use Pierotto\AccountSecurity\Passkey\Domain\ValueObject\PasskeyCredential;
use Symfony\Component\Serializer\SerializerInterface;
use Webauthn\AttestationStatement\AttestationStatementSupportManager;
use Webauthn\AttestationStatement\NoneAttestationStatementSupport;
use Webauthn\AttestationStatement\PackedAttestationStatementSupport;
use Webauthn\AuthenticatorAssertionResponse;
use Webauthn\AuthenticatorAssertionResponseValidator;
use Webauthn\AuthenticatorAttestationResponse;
use Webauthn\AuthenticatorAttestationResponseValidator;
use Webauthn\AuthenticatorSelectionCriteria;
use Webauthn\CeremonyStep\CeremonyStepManagerFactory;
use Webauthn\CredentialRecord;
use Webauthn\Denormalizer\WebauthnSerializerFactory;
use Webauthn\Exception\AuthenticatorResponseVerificationException;
use Webauthn\Exception\InvalidDataException;
use Webauthn\Exception\WebauthnException;
use Webauthn\PublicKeyCredential;
use Webauthn\PublicKeyCredentialCreationOptions;
use Webauthn\PublicKeyCredentialDescriptor;
use Webauthn\PublicKeyCredentialParameters;
use Webauthn\PublicKeyCredentialRequestOptions;
use Webauthn\PublicKeyCredentialRpEntity;
use Webauthn\PublicKeyCredentialUserEntity;

/**
 * Every passkey is bound to the relying party for good. Responses are still accepted from the exact
 * address of the site only.
 *
 * `packed` is supported although no attestation is requested: a browser may keep the self attestation of
 * a device, and refusing it would leave the device with a passkey the server does not know.
 */
final readonly class PasskeyCeremony implements PasskeyCeremonyInterface
{
    private const int RANDOM_BYTES = 32;

    private const int TIMEOUT_MILLISECONDS = PasskeyChallenges::TTL_SECONDS * 1000;

    private SerializerInterface $serializer;

    private AuthenticatorAttestationResponseValidator $authenticatorAttestationResponseValidator;

    private AuthenticatorAssertionResponseValidator $authenticatorAssertionResponseValidator;

    private string $rpId;

    /**
     * @param string|null $rpId by default the host of the origin without `www`
     *
     * @throws InvalidOriginException
     */
    public function __construct(
        string $origin,
        ?string $rpId = null,
        private PasskeyNamesResolver $passkeyNamesResolver = new PasskeyNamesResolver(new PasskeyAccountResolver([])),
    ) {
        $parts = \parse_url($origin);
        if (!\is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
            throw new InvalidOriginException();
        }

        $host = \strtolower($parts['host']);
        $this->rpId = $rpId ?? (\str_starts_with($host, 'www.') ? \substr($host, 4) : $host);
        if ($host !== $this->rpId && !\str_ends_with($host, '.' . $this->rpId)) {
            throw new InvalidOriginException();
        }

        $allowedOrigin = \strtolower($parts['scheme']) . '://' . $host . (isset($parts['port']) ? ':' . $parts['port'] : '');

        $algorithmManager = Manager::create()->add(ES256::create(), ESP256::create(), RS256::create());
        $attestationStatementSupportManager = new AttestationStatementSupportManager([
            new NoneAttestationStatementSupport(),
            new PackedAttestationStatementSupport($algorithmManager),
        ]);
        $this->serializer = new WebauthnSerializerFactory($attestationStatementSupportManager)->create();

        $ceremonyStepManagerFactory = new CeremonyStepManagerFactory();
        $ceremonyStepManagerFactory->setAllowedOrigins([$allowedOrigin]);
        $ceremonyStepManagerFactory->setAlgorithmManager($algorithmManager);
        $ceremonyStepManagerFactory->setAttestationStatementSupportManager($attestationStatementSupportManager);
        $this->authenticatorAttestationResponseValidator = new AuthenticatorAttestationResponseValidator(
            $ceremonyStepManagerFactory->creationCeremony(),
        );
        $this->authenticatorAssertionResponseValidator = new AuthenticatorAssertionResponseValidator(
            $ceremonyStepManagerFactory->requestCeremony(),
        );
    }

    public function registrationOptions(PasskeyAccountInterface $account, array $existing): string
    {
        $records = $this->records($existing);
        $names = $this->passkeyNamesResolver->namesOf($account);

        return $this->serialize(PublicKeyCredentialCreationOptions::create(
            PublicKeyCredentialRpEntity::create(id: $this->rpId),
            PublicKeyCredentialUserEntity::create(
                $names->userName,
                $records[0]->userHandle ?? \random_bytes(self::RANDOM_BYTES),
                $names->displayName,
            ),
            \random_bytes(self::RANDOM_BYTES),
            [
                PublicKeyCredentialParameters::createPk(Algorithms::COSE_ALGORITHM_ES256),
                PublicKeyCredentialParameters::createPk(Algorithms::COSE_ALGORITHM_RS256),
            ],
            AuthenticatorSelectionCriteria::create(
                userVerification: AuthenticatorSelectionCriteria::USER_VERIFICATION_REQUIREMENT_REQUIRED,
                residentKey: AuthenticatorSelectionCriteria::RESIDENT_KEY_REQUIREMENT_REQUIRED,
            ),
            PublicKeyCredentialCreationOptions::ATTESTATION_CONVEYANCE_PREFERENCE_NONE,
            $this->descriptors($records),
            self::TIMEOUT_MILLISECONDS,
        ));
    }

    public function register(string $options, string $response): PasskeyCredential
    {
        $creationOptions = $this->readStored($options, PublicKeyCredentialCreationOptions::class);

        $record = $this->refuseInvalid(function () use ($creationOptions, $response): CredentialRecord {
            $attestation = $this->deserialize($response, PublicKeyCredential::class)->response;
            if (!$attestation instanceof AuthenticatorAttestationResponse) {
                throw AuthenticatorResponseVerificationException::create('The response is not a registration.');
            }

            return $this->authenticatorAttestationResponseValidator->check($attestation, $creationOptions, $this->rpId);
        });

        $record->transports = \array_values(\array_filter($record->transports, \is_string(...)));

        return new PasskeyCredential(
            $this->encode($record->publicKeyCredentialId),
            $this->encode($record->userHandle),
            $this->serialize($record),
        );
    }

    public function assertionOptions(array $allowed = []): string
    {
        return $this->serialize(PublicKeyCredentialRequestOptions::create(
            \random_bytes(self::RANDOM_BYTES),
            $this->rpId,
            $this->descriptors($this->records($allowed)),
            PublicKeyCredentialRequestOptions::USER_VERIFICATION_REQUIREMENT_REQUIRED,
            self::TIMEOUT_MILLISECONDS,
        ));
    }

    public function credentialIdOf(string $response): string
    {
        $credential = $this->refuseInvalid(
            fn (): PublicKeyCredential => $this->deserialize($response, PublicKeyCredential::class),
        );

        return $this->encode($credential->rawId);
    }

    public function verify(string $options, string $response, PasskeyInterface $passkey): string
    {
        $requestOptions = $this->readStored($options, PublicKeyCredentialRequestOptions::class);
        if (PublicKeyCredentialRequestOptions::USER_VERIFICATION_REQUIREMENT_REQUIRED !== $requestOptions->userVerification) {
            throw new UnreadablePasskeyDataException(InvalidDataException::create($options, 'The options are not for a sign-in.'));
        }
        $stored = $this->readStored($passkey->getCredential(), CredentialRecord::class);

        $record = $this->refuseInvalid(function () use ($requestOptions, $response, $stored): CredentialRecord {
            $credential = $this->deserialize($response, PublicKeyCredential::class);
            if (!$credential->response instanceof AuthenticatorAssertionResponse) {
                throw AuthenticatorResponseVerificationException::create('The response is not a sign-in.');
            }
            if (!\hash_equals($stored->publicKeyCredentialId, $credential->rawId)) {
                throw AuthenticatorResponseVerificationException::create('The response belongs to another passkey.');
            }

            return $this->authenticatorAssertionResponseValidator->check(
                $stored,
                $credential->response,
                $requestOptions,
                $this->rpId,
                [] === $requestOptions->allowCredentials ? null : $stored->userHandle,
            );
        });

        return $this->serialize($record);
    }

    /**
     * @template T of object
     *
     * @param \Closure(): T $check
     *
     * @throws InvalidPasskeyResponseException
     *
     * @return T
     */
    private function refuseInvalid(\Closure $check): object
    {
        return $this->translateFailure($check, InvalidPasskeyResponseException::class);
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @throws UnreadablePasskeyDataException
     *
     * @return T
     */
    private function readStored(string $json, string $class): object
    {
        return $this->translateFailure(
            fn (): object => $this->deserialize($json, $class),
            UnreadablePasskeyDataException::class,
        );
    }

    /**
     * The library checks only part of what it reads. The rest fails inside the CBOR, COSE, base64 and
     * serializer code it uses, or on a PHP type, so its own exception type is not enough.
     *
     * @template T of object
     *
     * @param \Closure(): T $step
     * @param class-string<InvalidPasskeyResponseException|UnreadablePasskeyDataException> $failure
     *
     * @throws InvalidPasskeyResponseException
     * @throws UnreadablePasskeyDataException
     *
     * @return T
     */
    private function translateFailure(\Closure $step, string $failure): object
    {
        try {
            return $step();
        } catch (WebauthnException|\JsonException|\InvalidArgumentException|\RuntimeException|\ErrorException|\TypeError|\AssertionError $exception) {
            throw new $failure($exception);
        }
    }

    /**
     * @param list<PasskeyInterface> $passkeys
     *
     * @throws UnreadablePasskeyDataException
     *
     * @return list<CredentialRecord>
     */
    private function records(array $passkeys): array
    {
        return \array_map(
            fn (PasskeyInterface $passkey): CredentialRecord => $this->readStored($passkey->getCredential(), CredentialRecord::class),
            $passkeys,
        );
    }

    /**
     * @param list<CredentialRecord> $records
     *
     * @return list<PublicKeyCredentialDescriptor>
     */
    private function descriptors(array $records): array
    {
        return \array_map(
            static fn (CredentialRecord $record): PublicKeyCredentialDescriptor => $record->getPublicKeyCredentialDescriptor(),
            $records,
        );
    }

    private function serialize(CredentialRecord|PublicKeyCredentialCreationOptions|PublicKeyCredentialRequestOptions $data): string
    {
        return $this->serializer->serialize($data, 'json');
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function deserialize(string $json, string $class): object
    {
        $object = $this->serializer->deserialize($json, $class, 'json');
        if (!$object instanceof $class) {
            throw InvalidDataException::create($object, \sprintf('The data does not describe %s.', $class));
        }

        return $object;
    }

    private function encode(string $bytes): string
    {
        return \sodium_bin2base64($bytes, \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
    }
}
