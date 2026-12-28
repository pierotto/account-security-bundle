<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Passkey\Domain\Enum;

enum PasskeyTicketPurpose: string
{
    /** Challenge for signing in. */
    case SignIn = 'sign_in';

    /** Challenge for registering a new passkey. */
    case Registration = 'registration';

    /** Challenge for confirming a sensitive action with a passkey of the account. */
    case ConfirmationChallenge = 'confirmation_challenge';

    /** Proof that a sensitive action was just confirmed. */
    case Confirmation = 'confirmation';

    /** Link that sets up a passkey and replaces the earlier ones. */
    case SetupLink = 'setup_link';
}
