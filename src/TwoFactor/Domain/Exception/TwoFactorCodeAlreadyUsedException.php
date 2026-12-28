<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\TwoFactor\Domain\Exception;

final class TwoFactorCodeAlreadyUsedException extends \Exception
{
    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct('The code of the app was used already.', previous: $previous);
    }
}
