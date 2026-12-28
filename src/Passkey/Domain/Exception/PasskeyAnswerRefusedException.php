<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Passkey\Domain\Exception;

use Pierotto\AccountSecurity\Passkey\Domain\Model\PasskeyInterface;

/**
 * A registration or a confirmation was answered with something the server does not accept. The message
 * is for the log only, the client should hear one answer for every reason.
 */
final class PasskeyAnswerRefusedException extends \Exception
{
    private function __construct(
        string $reason,
        public readonly ?PasskeyInterface $passkey = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($reason, previous: $previous);
    }

    public static function ticketNotValid(): self
    {
        return new self('The ticket is unknown, spent, expired, or not of this purpose and account.');
    }

    public static function unreadableResponse(InvalidPasskeyResponseException $previous): self
    {
        return new self('The response names no passkey.', previous: $previous);
    }

    public static function passkeyOfAnotherAccount(?PasskeyInterface $passkey): self
    {
        return new self('The response names no passkey of the account.', $passkey);
    }

    public static function invalidResponse(InvalidPasskeyResponseException $previous, ?PasskeyInterface $passkey = null): self
    {
        return new self('The response does not prove the passkey.', $passkey, $previous);
    }
}
