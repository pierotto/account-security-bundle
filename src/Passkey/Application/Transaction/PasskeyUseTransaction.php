<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Passkey\Application\Transaction;

use Pierotto\AccountSecurity\Passkey\Domain\Ceremony\PasskeyCeremonyInterface;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\InvalidPasskeyResponseException;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\PasskeyNotFoundException;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\UnreadablePasskeyDataException;
use Pierotto\AccountSecurity\Passkey\Domain\Model\PasskeyAccountInterface;
use Pierotto\AccountSecurity\Passkey\Domain\Model\PasskeyInterface;
use Pierotto\AccountSecurity\Passkey\Domain\Repository\PasskeyRepositoryInterface;
use Pierotto\SymfonyCore\Domain\Clock\ClockInterface;
use Pierotto\SymfonyCore\Domain\Exception\EntityNotFoundException;

/**
 * Verifies the answer against the passkey as it is under the lock: it may have been removed since it was
 * read, or its signature counter moved by another use.
 */
final readonly class PasskeyUseTransaction
{
    public function __construct(
        private PasskeyTransaction $passkeyTransaction,
        private PasskeyRepositoryInterface $passkeyRepository,
        private PasskeyCeremonyInterface $passkeyCeremony,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @throws EntityNotFoundException when the account was deleted
     * @throws InvalidPasskeyResponseException
     * @throws PasskeyNotFoundException
     * @throws UnreadablePasskeyDataException
     */
    public function run(PasskeyAccountInterface $account, PasskeyInterface $passkey, string $options, string $response): void
    {
        $refusal = $this->passkeyTransaction->run($account, function () use ($account, $passkey, $options, $response): InvalidPasskeyResponseException|PasskeyNotFoundException|null {
            if (!\in_array($passkey, $this->passkeyRepository->lockAllOf($account->getAccountId()), true)) {
                return new PasskeyNotFoundException();
            }

            try {
                $credential = $this->passkeyCeremony->verify($options, $response, $passkey);
            } catch (InvalidPasskeyResponseException $e) {
                return $e;
            }

            $passkey->recordUse($credential, $this->clock->now());

            return null;
        });

        if (null !== $refusal) {
            throw $refusal;
        }
    }
}
