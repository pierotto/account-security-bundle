<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\TwoFactor\Domain\Exception;

final class InvalidTwoFactorCodeException extends \Exception
{
    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct('The code is neither a current one of the app nor an unused backup code.', previous: $previous);
    }
}
