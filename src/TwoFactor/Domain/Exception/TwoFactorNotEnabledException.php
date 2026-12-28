<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\TwoFactor\Domain\Exception;

final class TwoFactorNotEnabledException extends \Exception
{
    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct('The account does not have two-factor authentication.', previous: $previous);
    }
}
