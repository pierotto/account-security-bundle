<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Passkey\Domain\Exception;

/**
 * A mistake of the caller: changes of such an account would not be saved with its passkeys.
 */
final class DetachedAccountException extends \Exception
{
    public function __construct()
    {
        parent::__construct('The account is an entity the default entity manager does not manage. Load it again.');
    }
}
