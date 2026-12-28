<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Passkey\Domain\Exception;

final class TicketStorageException extends \Exception
{
    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct('The ticket cache did not save or delete an item.', previous: $previous);
    }
}
