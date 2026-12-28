<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Passkey\Domain\Exception;

/**
 * Thrown by the application, with its own reason as the previous exception.
 */
final class PasskeyAccountRefusedException extends \Exception
{
    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct('The account may not sign in.', previous: $previous);
    }
}
