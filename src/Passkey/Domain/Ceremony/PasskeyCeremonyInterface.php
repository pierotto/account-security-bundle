<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Passkey\Domain\Ceremony;

use Pierotto\AccountSecurity\Passkey\Domain\Exception\InvalidPasskeyResponseException;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\UnreadablePasskeyDataException;
use Pierotto\AccountSecurity\Passkey\Domain\Model\PasskeyAccountInterface;
use Pierotto\AccountSecurity\Passkey\Domain\Model\PasskeyInterface;
use Pierotto\AccountSecurity\Passkey\Domain\ValueObject\PasskeyCredential;

/**
 * Options and responses are JSON in the browser's WebAuthn format. The ceremony stores nothing: the
 * caller keeps the options between the two requests and hands them back with the response.
 */
interface PasskeyCeremonyInterface
{
    /**
     * @param list<PasskeyInterface> $existing every passkey of the account
     *
     * @throws UnreadablePasskeyDataException
     */
    public function registrationOptions(PasskeyAccountInterface $account, array $existing): string;

    /**
     * @throws InvalidPasskeyResponseException
     * @throws UnreadablePasskeyDataException
     */
    public function register(string $options, string $response): PasskeyCredential;

    /**
     * @param list<PasskeyInterface> $allowed empty for a sign-in, where the browser offers the accounts itself
     *
     * @throws UnreadablePasskeyDataException
     */
    public function assertionOptions(array $allowed = []): string;

    /**
     * The id to find the passkey by. It proves nothing until verify() has passed.
     *
     * @throws InvalidPasskeyResponseException
     */
    public function credentialIdOf(string $response): string;

    /**
     * @throws InvalidPasskeyResponseException
     * @throws UnreadablePasskeyDataException
     *
     * @return string the credential with the new signature counter, for PasskeyInterface::recordUse()
     */
    public function verify(string $options, string $response, PasskeyInterface $passkey): string;
}
