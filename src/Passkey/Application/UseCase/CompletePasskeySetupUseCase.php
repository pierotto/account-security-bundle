<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Passkey\Application\UseCase;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Pierotto\AccountSecurity\Passkey\Application\Dto\NewPasskey;
use Pierotto\AccountSecurity\Passkey\Application\Factory\PasskeyFactory;
use Pierotto\AccountSecurity\Passkey\Application\Link\PasskeySetupLinks;
use Pierotto\AccountSecurity\Passkey\Application\Resolver\PasskeyAccountResolver;
use Pierotto\AccountSecurity\Passkey\Application\Resolver\PasskeySetupAccountResolver;
use Pierotto\AccountSecurity\Passkey\Application\Transaction\PasskeyTransaction;
use Pierotto\AccountSecurity\Passkey\Domain\Enum\PasskeyChangeType;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\PasskeyAlreadyRegisteredException;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\PasskeyAnswerRefusedException;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\PasskeySetupLinkGoneException;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\TicketStorageException;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\UnknownAccountGroupException;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\UnreadablePasskeyDataException;
use Pierotto\AccountSecurity\Passkey\Domain\Model\PasskeyAccountInterface;
use Pierotto\AccountSecurity\Passkey\Domain\Repository\PasskeyRepositoryInterface;
use Pierotto\AccountSecurity\Passkey\Domain\ValueObject\PasskeyChange;
use Pierotto\SymfonyCore\Domain\Exception\EntityNotFoundException;

/**
 * A refused answer leaves the link usable. The new passkey replaces every earlier one, because the link
 * also serves an account that lost its device.
 */
final readonly class CompletePasskeySetupUseCase
{
    public function __construct(
        private PasskeySetupAccountResolver $passkeySetupAccountResolver,
        private PasskeyFactory $passkeyFactory,
        private PasskeyRepositoryInterface $passkeyRepository,
        private PasskeyTransaction $passkeyTransaction,
        private PasskeyAccountResolver $passkeyAccountResolver,
        private PasskeySetupLinks $passkeySetupLinks,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @throws PasskeySetupLinkGoneException
     * @throws PasskeyAnswerRefusedException
     * @throws PasskeyAlreadyRegisteredException
     * @throws UnreadablePasskeyDataException
     * @throws UnknownAccountGroupException
     * @throws TicketStorageException
     */
    public function execute(#[\SensitiveParameter] string $link, string $group, NewPasskey $input): PasskeyAccountInterface
    {
        $account = $this->passkeySetupAccountResolver->resolve($link, $group);
        $accountId = $account->getAccountId();
        $provider = $this->passkeyAccountResolver->providerOf($group);
        $passkey = $this->passkeyFactory->create($accountId, $input);

        $work = function () use ($account, $accountId, $provider, $passkey, $link, $group): ?PasskeySetupLinkGoneException {
            try {
                // Once more: another setup may have used the link, or the account may be blocked since.
                $this->passkeySetupAccountResolver->resolve($link, $group);
            } catch (PasskeySetupLinkGoneException $e) {
                return $e;
            }

            // Before the earlier ones are locked: two accounts that lock neighbouring rows first
            // and insert between them second would end in a deadlock.
            $this->entityManager->persist($passkey);

            try {
                $this->entityManager->flush();
            } catch (UniqueConstraintViolationException $e) {
                throw new PasskeyAlreadyRegisteredException($e);
            }

            foreach ($this->passkeyRepository->lockAllOf($accountId) as $earlier) {
                if ($earlier !== $passkey) {
                    $this->entityManager->remove($earlier);
                }
            }

            $provider->onPasskeyChange($account, new PasskeyChange(PasskeyChangeType::SetUp, $passkey));
            $this->entityManager->flush();
            // Last, but still under the lock: another setup with the same link waits for it.
            $this->passkeySetupLinks->revokeAll($accountId);

            return null;
        };

        try {
            $gone = $this->passkeyTransaction->run($account, $work);
        } catch (EntityNotFoundException $e) {
            $gone = new PasskeySetupLinkGoneException($e);
        }

        if (null !== $gone) {
            throw $gone;
        }

        return $account;
    }
}
