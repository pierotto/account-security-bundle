<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Passkey\Domain\Enum;

enum PasskeyChangeType: string
{
    /** The account registered another passkey. */
    case Added = 'added';

    /** The account removed one of its passkeys. */
    case Removed = 'removed';

    /** A setup link registered a passkey, which replaced all the earlier ones. */
    case SetUp = 'set_up';

    /** All passkeys were removed and a new setup link follows. */
    case Reset = 'reset';
}
