<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\TwoFactor\Domain\Exception;

final class TooManyTwoFactorAttemptsException extends \Exception
{
    public function __construct(public readonly \DateTimeImmutable $retryAfter)
    {
        parent::__construct('The account has used up its attempts to give a code.');
    }
}
