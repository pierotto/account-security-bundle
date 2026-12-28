<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\TwoFactor\Domain\Exception;

/**
 * Our own stored secret is broken. Nothing the user can fix by trying again.
 */
final class InvalidTwoFactorSecretException extends \Exception
{
    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct('The secret of the authenticator app is empty or cannot be read.', previous: $previous);
    }
}
