<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Passkey\Domain\Exception;

/**
 * Our own stored credential or options are broken. Nothing the user can fix by trying again.
 */
final class UnreadablePasskeyDataException extends \Exception
{
    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct('The stored passkey data cannot be read.', previous: $previous);
    }
}
