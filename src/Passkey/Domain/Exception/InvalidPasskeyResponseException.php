<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Passkey\Domain\Exception;

final class InvalidPasskeyResponseException extends \Exception
{
    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct('The passkey response is not valid.', previous: $previous);
    }
}
