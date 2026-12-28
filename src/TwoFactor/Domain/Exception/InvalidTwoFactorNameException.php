<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\TwoFactor\Domain\Exception;

final class InvalidTwoFactorNameException extends \Exception
{
    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct('The name for the authenticator app must not contain a colon.', previous: $previous);
    }
}
