<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Passkey\Application\UseCase;

use Pierotto\AccountSecurity\Passkey\Application\Challenge\PasskeyChallenges;
use Pierotto\AccountSecurity\Passkey\Application\Dto\PasskeyOptions;
use Pierotto\AccountSecurity\Passkey\Domain\Ceremony\PasskeyCeremonyInterface;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\TicketStorageException;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\UnreadablePasskeyDataException;

/**
 * The options name no passkey: the browser offers the accounts it holds, and the answer does not reveal
 * which accounts exist.
 */
final readonly class StartPasskeySignInUseCase
{
    public function __construct(
        private PasskeyCeremonyInterface $passkeyCeremony,
        private PasskeyChallenges $passkeyChallenges,
    ) {
    }

    /**
     * @param string $area what else the sign-in must stay in, when one group signs in at more places
     *
     * @throws UnreadablePasskeyDataException
     * @throws TicketStorageException
     */
    public function execute(string $group, string $area = ''): PasskeyOptions
    {
        return $this->passkeyChallenges->issueForSignIn($group, $area, $this->passkeyCeremony->assertionOptions());
    }
}
