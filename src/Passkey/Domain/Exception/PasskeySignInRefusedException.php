<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Passkey\Domain\Exception;

use Pierotto\AccountSecurity\Passkey\Domain\Model\PasskeyInterface;

/**
 * The message is for the log only, the client should hear one answer for every reason. There are two
 * exceptions: `$unknownPasskey` lets the browser forget a passkey removed on the server, and a refused
 * account may hear why, because it has proven its passkey.
 */
final class PasskeySignInRefusedException extends \Exception
{
    private function __construct(
        string $reason,
        public readonly ?PasskeyInterface $passkey = null,
        ?\Throwable $previous = null,
        public readonly bool $unknownPasskey = false,
        public readonly ?\Throwable $accountRefusal = null,
    ) {
        parent::__construct($reason, previous: $previous);
    }

    public static function ticketNotValid(): self
    {
        return new self('The ticket is unknown, spent, expired, or not a sign-in of this group and area.');
    }

    public static function unreadableResponse(InvalidPasskeyResponseException $previous): self
    {
        return new self('The response names no passkey.', previous: $previous);
    }

    public static function unknownPasskey(): self
    {
        return new self('No passkey has the credential id of the response.', unknownPasskey: true);
    }

    public static function passkeyOfAnotherGroup(PasskeyInterface $passkey): self
    {
        return new self('The passkey belongs to another group of accounts.', $passkey);
    }

    public static function invalidResponse(PasskeyInterface $passkey, InvalidPasskeyResponseException $previous): self
    {
        return new self('The response does not prove the passkey.', $passkey, $previous);
    }

    public static function accountNotFound(PasskeyInterface $passkey): self
    {
        return new self('The account of the passkey no longer exists.', $passkey);
    }

    /**
     * The reason is not the previous exception: a firewall that finds an authentication exception in the
     * chain answers instead of the application.
     */
    public static function accountRefused(PasskeyInterface $passkey, PasskeyAccountRefusedException $refusal): self
    {
        return new self('The application refused the account.', $passkey, accountRefusal: $refusal->getPrevious() ?? $refusal);
    }
}
