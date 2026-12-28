<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\TwoFactor\Domain\Exception;

final class InvalidBackupCodeHashException extends \Exception
{
    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct('The value is neither a hash of a backup code nor a SHA-256 to convert.', previous: $previous);
    }
}
