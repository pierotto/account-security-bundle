<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Passkey\Domain\Exception;

final class PasskeyAlreadyRegisteredException extends \Exception
{
    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct('A passkey with this credential id is registered already.', previous: $previous);
    }
}
