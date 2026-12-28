<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\TwoFactor\Application;

use Doctrine\ORM\EntityManagerInterface;
use Pierotto\AccountSecurity\Shared\Domain\Exception\DetachedAccountException;
use Pierotto\AccountSecurity\Shared\Domain\Exception\LockUnavailableException;
use Pierotto\AccountSecurity\TwoFactor\Application\BackupCode\BackupCodes;
use Pierotto\AccountSecurity\TwoFactor\Application\Limiter\TwoFactorAttempts;
use Pierotto\AccountSecurity\TwoFactor\Domain\AuthenticatorApp\AuthenticatorAppInterface;
use Pierotto\AccountSecurity\TwoFactor\Domain\Exception\InvalidTwoFactorCodeException;
use Pierotto\AccountSecurity\TwoFactor\Domain\Exception\InvalidTwoFactorSecretException;
use Pierotto\AccountSecurity\TwoFactor\Domain\Exception\OpenTransactionException;
use Pierotto\AccountSecurity\TwoFactor\Domain\Exception\TooManyTwoFactorAttemptsException;
use Pierotto\AccountSecurity\TwoFactor\Domain\Exception\TwoFactorCodeAlreadyUsedException;
use Pierotto\AccountSecurity\TwoFactor\Domain\Model\TwoFactorAccountInterface;
use Pierotto\SymfonyCore\Domain\Clock\ClockInterface;
use Pierotto\SymfonyCore\Domain\Exception\EntityNotFoundException;
use Pierotto\SymfonyCore\Domain\Transaction\TransactionInterface;

/**
 * Accepts a code of the authenticator app or a backup code, each of them once.
 */
final readonly class TwoFactorCodeVerifier
{
    public function __construct(
        private TwoFactorAttempts $twoFactorAttempts,
        private AuthenticatorAppInterface $authenticatorApp,
        private BackupCodes $backupCodes,
        private TransactionInterface $transaction,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @throws DetachedAccountException
     * @throws EntityNotFoundException when the account was deleted
     * @throws InvalidTwoFactorCodeException also when the account does not have two-factor authentication
     * @throws InvalidTwoFactorSecretException
     * @throws LockUnavailableException
     * @throws OpenTransactionException
     * @throws TooManyTwoFactorAttemptsException
     * @throws TwoFactorCodeAlreadyUsedException
     */
    public function verify(TwoFactorAccountInterface $account, #[\SensitiveParameter] string $code): void
    {
        if (!$this->entityManager->contains($account)) {
            throw new DetachedAccountException();
        }

        if ($this->entityManager->getConnection()->isTransactionActive()) {
            throw new OpenTransactionException();
        }

        $this->twoFactorAttempts->spend($account->getAccountId());

        // The row of the account is locked and read again: of two requests with one code the second
        // waits and finds it used.
        $refusal = $this->transaction->run(fn (): InvalidTwoFactorCodeException|TwoFactorCodeAlreadyUsedException|null => $this->spend($account, $code), $account);

        if (null !== $refusal) {
            throw $refusal;
        }

        $this->twoFactorAttempts->giveBack($account->getAccountId());
    }

    /**
     * @throws InvalidTwoFactorSecretException
     */
    private function spend(TwoFactorAccountInterface $account, #[\SensitiveParameter] string $code): InvalidTwoFactorCodeException|TwoFactorCodeAlreadyUsedException|null
    {
        $state = $account->getTwoFactorState();
        if (null === $state) {
            return new InvalidTwoFactorCodeException();
        }

        $timeStep = $this->authenticatorApp->findTimeStep($state->secret, $code, $this->clock->now());
        if (null !== $timeStep && $state->isUsed($timeStep)) {
            return new TwoFactorCodeAlreadyUsedException();
        }

        $spent = null === $timeStep ? $this->backupCodes->spend($state, $code) : $state->withLastTimeStep($timeStep);
        if (null === $spent) {
            return new InvalidTwoFactorCodeException();
        }

        $account->setTwoFactorState($spent);

        return null;
    }
}
