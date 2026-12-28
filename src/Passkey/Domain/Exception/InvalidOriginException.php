<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Passkey\Domain\Exception;

final class InvalidOriginException extends \Exception
{
    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct('The origin is not an address of a site, or the relying party is not its domain or a parent of it.', previous: $previous);
    }
}
