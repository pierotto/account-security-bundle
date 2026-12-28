<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Passkey\Domain\Exception;

final class NoPasskeyToConfirmWithException extends \Exception
{
    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct('The account has no passkey to confirm with.', previous: $previous);
    }
}
