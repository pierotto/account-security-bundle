<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Passkey\Application\UseCase;

use Pierotto\AccountSecurity\Passkey\Application\Challenge\PasskeyChallenges;
use Pierotto\AccountSecurity\Passkey\Application\Dto\PasskeyOptions;
use Pierotto\AccountSecurity\Passkey\Application\Resolver\PasskeySetupAccountResolver;
use Pierotto\AccountSecurity\Passkey\Domain\Ceremony\PasskeyCeremonyInterface;
use Pierotto\AccountSecurity\Passkey\Domain\Enum\PasskeyTicketPurpose;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\PasskeySetupLinkGoneException;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\TicketStorageException;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\UnknownAccountGroupException;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\UnreadablePasskeyDataException;
use Pierotto\AccountSecurity\Passkey\Domain\Repository\PasskeyRepositoryInterface;

final readonly class StartPasskeySetupUseCase
{
    public function __construct(
        private PasskeySetupAccountResolver $passkeySetupAccountResolver,
        private PasskeyRepositoryInterface $passkeyRepository,
        private PasskeyCeremonyInterface $passkeyCeremony,
        private PasskeyChallenges $passkeyChallenges,
    ) {
    }

    /**
     * @throws PasskeySetupLinkGoneException
     * @throws UnreadablePasskeyDataException
     * @throws UnknownAccountGroupException
     * @throws TicketStorageException
     */
    public function execute(#[\SensitiveParameter] string $link, string $group): PasskeyOptions
    {
        $account = $this->passkeySetupAccountResolver->resolve($link, $group);
        $accountId = $account->getAccountId();
        $options = $this->passkeyCeremony->registrationOptions($account, $this->passkeyRepository->findAllOf($accountId));

        return $this->passkeyChallenges->issueForAccount(PasskeyTicketPurpose::Registration, $accountId, $options);
    }
}
