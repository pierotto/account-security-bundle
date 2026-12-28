<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Passkey\Domain\Repository;

use Pierotto\AccountSecurity\Passkey\Domain\Model\PasskeyInterface;
use Pierotto\AccountSecurity\Passkey\Domain\ValueObject\PasskeyCredential;
use Pierotto\AccountSecurity\Shared\Domain\ValueObject\AccountId;
use Pierotto\SymfonyCore\Domain\Repository\GenericRepositoryInterface;

/**
 * @extends GenericRepositoryInterface<PasskeyInterface>
 */
interface PasskeyRepositoryInterface extends GenericRepositoryInterface
{
    public function create(AccountId $accountId, string $name, PasskeyCredential $credential): PasskeyInterface;

    /**
     * @return list<PasskeyInterface> the oldest first
     */
    public function findAllOf(AccountId $accountId): array;

    /**
     * Locks the rows until the end of the transaction and reads their current state.
     *
     * @return list<PasskeyInterface> the oldest first
     */
    public function lockAllOf(AccountId $accountId): array;

    /**
     * @param string $id as the client sends it, a UUID or a ULID, not necessarily a valid one
     */
    public function findOneOf(AccountId $accountId, string $id): ?PasskeyInterface;

    public function findOneByCredentialId(string $credentialId): ?PasskeyInterface;

    public function hasAny(AccountId $accountId): bool;
}
