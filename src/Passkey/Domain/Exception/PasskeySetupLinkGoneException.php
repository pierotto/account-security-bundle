<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Passkey\Domain\Exception;

/**
 * The reason is not told apart, so a guessed link reveals nothing.
 */
final class PasskeySetupLinkGoneException extends \Exception
{
    /**
     * @param \Throwable|null $accountRefusal why the application refused the account, for the log only
     */
    public function __construct(public readonly ?\Throwable $accountRefusal = null)
    {
        parent::__construct('The passkey setup link is unknown, expired, used or revoked.');
    }
}
