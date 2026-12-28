<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Passkey\Domain\Exception;

final class LastPasskeyException extends \Exception
{
    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct('The last passkey of an account that cannot sign in without it cannot be removed.', previous: $previous);
    }
}
