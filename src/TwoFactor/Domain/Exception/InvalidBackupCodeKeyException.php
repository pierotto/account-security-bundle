<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\TwoFactor\Domain\Exception;

final class InvalidBackupCodeKeyException extends \Exception
{
    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct('The key for backup codes has fewer than 32 bytes.', previous: $previous);
    }
}
