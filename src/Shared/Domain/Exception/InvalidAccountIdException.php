<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Shared\Domain\Exception;

final class InvalidAccountIdException extends \Exception
{
    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct('The group or the id of the account is empty, too long or not visible ASCII.', previous: $previous);
    }
}
