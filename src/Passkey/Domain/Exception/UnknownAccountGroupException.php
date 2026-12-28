<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Passkey\Domain\Exception;

final class UnknownAccountGroupException extends \Exception
{
    public function __construct(public readonly string $group)
    {
        parent::__construct(\sprintf('No passkey account provider serves the group "%s".', $group));
    }
}
