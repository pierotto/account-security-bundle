<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\TwoFactor\Application;

use Pierotto\AccountSecurity\Shared\Domain\Exception\LockUnavailableException;
use Pierotto\AccountSecurity\TwoFactor\Application\BackupCode\BackupCodes;
use Pierotto\AccountSecurity\TwoFactor\Application\Dto\TwoFactorSetup;
use Pierotto\AccountSecurity\TwoFactor\Application\Limiter\TwoFactorAttempts;
use Pierotto\AccountSecurity\TwoFactor\Domain\AuthenticatorApp\AuthenticatorAppInterface;
use Pierotto\AccountSecurity\TwoFactor\Domain\Exception\InvalidTwoFactorCodeException;
use Pierotto\AccountSecurity\TwoFactor\Domain\Exception\InvalidTwoFactorNameException;
use Pierotto\AccountSecurity\TwoFactor\Domain\Exception\InvalidTwoFactorSecretException;
use Pierotto\AccountSecurity\TwoFactor\Domain\Exception\TooManyTwoFactorAttemptsException;
use Pierotto\AccountSecurity\TwoFactor\Domain\Exception\TwoFactorCodeAlreadyUsedException;
use Pierotto\AccountSecurity\TwoFactor\Domain\Exception\TwoFactorNotEnabledException;
use Pierotto\AccountSecurity\TwoFactor\Domain\Model\TwoFactorAccountInterface;
use Pierotto\AccountSecurity\TwoFactor\Domain\ValueObject\TwoFactorState;
use Pierotto\SymfonyCore\Domain\Clock\ClockInterface;

/**
 * Changes the state of the account and does not save it: the application ends the sessions of the
 * account in the same transaction.
 */
final readonly class TwoFactorEnrolment
{
    public function __construct(
        private TwoFactorAttempts $twoFactorAttempts,
        private AuthenticatorAppInterface $authenticatorApp,
        private BackupCodes $backupCodes,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Changes nothing yet, not even an app the account has.
     *
     * @throws InvalidTwoFactorNameException
     */
    public function start(TwoFactorAccountInterface $account): TwoFactorSetup
    {
        $secret = $this->authenticatorApp->generateSecret();

        return new TwoFactorSetup($secret, $this->authenticatorApp->getProvisioningUri($secret, $account->getTwoFactorName()));
    }

    /**
     * Turns two-factor authentication on, or moves it to another app, once a code proves that the app
     * holds the secret.
     *
     * @param string $secret from start(), kept by the server. One sent by the client would let it choose
     *                       a secret the account never saw.
     *
     * @throws InvalidTwoFactorCodeException
     * @throws InvalidTwoFactorSecretException
     * @throws LockUnavailableException
     * @throws TooManyTwoFactorAttemptsException
     * @throws TwoFactorCodeAlreadyUsedException when the account has this secret and used the code
     *
     * @return list<string> the backup codes, to be shown only now
     */
    public function confirm(TwoFactorAccountInterface $account, #[\SensitiveParameter] string $secret, #[\SensitiveParameter] string $code): array
    {
        $this->twoFactorAttempts->spend($account->getAccountId());

        $timeStep = $this->authenticatorApp->findTimeStep($secret, $code, $this->clock->now()) ?? throw new InvalidTwoFactorCodeException();
        $current = $account->getTwoFactorState();
        if (null !== $current && \hash_equals($current->secret, $secret) && $current->isUsed($timeStep)) {
            throw new TwoFactorCodeAlreadyUsedException();
        }

        $codes = $this->backupCodes->generate();
        $account->setTwoFactorState(new TwoFactorState($secret, $timeStep, $this->backupCodes->hashAll($codes)));
        $this->twoFactorAttempts->giveBack($account->getAccountId());

        return $codes;
    }

    /**
     * The earlier codes stop working.
     *
     * @throws TwoFactorNotEnabledException
     *
     * @return list<string> the backup codes, to be shown only now
     */
    public function regenerateBackupCodes(TwoFactorAccountInterface $account): array
    {
        $state = $account->getTwoFactorState() ?? throw new TwoFactorNotEnabledException();
        $codes = $this->backupCodes->generate();
        $account->setTwoFactorState($state->withBackupCodeHashes($this->backupCodes->hashAll($codes)));

        return $codes;
    }

    public function disable(TwoFactorAccountInterface $account): void
    {
        $account->setTwoFactorState(null);
    }
}
