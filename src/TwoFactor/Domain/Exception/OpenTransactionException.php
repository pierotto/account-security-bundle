<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\TwoFactor\Domain\Exception;

/**
 * A mistake of the caller.
 */
final class OpenTransactionException extends \Exception
{
    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct('A code cannot be verified inside a transaction, a rollback would make it valid again.', previous: $previous);
    }
}
