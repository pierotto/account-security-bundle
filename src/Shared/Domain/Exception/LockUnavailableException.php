<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Shared\Domain\Exception;

final class LockUnavailableException extends \Exception
{
    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct('The lock could not be acquired.', previous: $previous);
    }
}
