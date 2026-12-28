<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\TwoFactor\Domain\Model;

use Pierotto\AccountSecurity\Shared\Domain\ValueObject\AccountId;
use Pierotto\AccountSecurity\TwoFactor\Domain\ValueObject\TwoFactorState;

/**
 * An entity that keeps the two-factor state of an account. It need not be the user.
 */
interface TwoFactorAccountInterface
{
    public function getAccountId(): AccountId;

    /**
     * Tells accounts apart in the authenticator app, usually the e-mail. Without a colon.
     */
    public function getTwoFactorName(): string;

    /**
     * Null when two-factor authentication is off.
     */
    public function getTwoFactorState(): ?TwoFactorState;

    public function setTwoFactorState(?TwoFactorState $state): void;
}
