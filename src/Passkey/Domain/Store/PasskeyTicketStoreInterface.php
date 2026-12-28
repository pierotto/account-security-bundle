<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Passkey\Domain\Store;

use Pierotto\AccountSecurity\Passkey\Domain\Exception\TicketStorageException;
use Pierotto\AccountSecurity\Passkey\Domain\ValueObject\PasskeyTicket;
use Pierotto\AccountSecurity\Shared\Domain\Exception\LockUnavailableException;

interface PasskeyTicketStoreInterface
{
    /**
     * @param positive-int $ttlSeconds
     *
     * @throws TicketStorageException
     *
     * @return string the opaque id the client presents later
     */
    public function issue(PasskeyTicket $ticket, int $ttlSeconds): string;

    public function find(#[\SensitiveParameter] string $id): ?PasskeyTicket;

    /**
     * Finds the ticket and deletes it, so a second call returns null.
     *
     * @throws LockUnavailableException
     * @throws TicketStorageException when it cannot be deleted, it is not returned then
     */
    public function take(#[\SensitiveParameter] string $id): ?PasskeyTicket;
}
