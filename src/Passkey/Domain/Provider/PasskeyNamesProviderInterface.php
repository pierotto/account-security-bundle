<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Passkey\Domain\Provider;

use Pierotto\AccountSecurity\Passkey\Domain\Model\PasskeyAccountInterface;
use Pierotto\AccountSecurity\Passkey\Domain\ValueObject\PasskeyNames;

/**
 * For a group whose accounts cannot name themselves, for example because the names are translated.
 */
interface PasskeyNamesProviderInterface extends PasskeyAccountProviderInterface
{
    /**
     * Replaces both names of the account in the options for a new passkey. Called outside the transaction.
     */
    public function namesOf(PasskeyAccountInterface $account): PasskeyNames;
}
