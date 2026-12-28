<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Passkey\Domain\Store;

use Pierotto\AccountSecurity\Passkey\Domain\Exception\TicketStorageException;
use Pierotto\AccountSecurity\Shared\Domain\Exception\LockUnavailableException;
use Pierotto\AccountSecurity\Shared\Domain\ValueObject\AccountId;

/**
 * Every setup link carries the generation its account had when the link was issued. Ending the
 * generation ends all those links at once.
 */
interface SetupLinkGenerationStoreInterface
{
    /**
     * The current generation, or a new one, kept for at least the given time from now.
     *
     * @param positive-int $ttlSeconds
     *
     * @throws LockUnavailableException
     * @throws TicketStorageException
     */
    public function keep(AccountId $accountId, int $ttlSeconds): string;

    /**
     * False also when the account has no generation.
     */
    public function isCurrent(AccountId $accountId, string $generation): bool;

    /**
     * @throws LockUnavailableException
     * @throws TicketStorageException
     */
    public function end(AccountId $accountId): void;
}
