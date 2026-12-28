<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Passkey\Infrastructure\Cache;

use Pierotto\AccountSecurity\Passkey\Domain\Enum\PasskeyTicketPurpose;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\TicketStorageException;
use Pierotto\AccountSecurity\Passkey\Domain\Store\PasskeyTicketStoreInterface;
use Pierotto\AccountSecurity\Passkey\Domain\ValueObject\PasskeyTicket;
use Pierotto\AccountSecurity\Shared\Application\Lock\NamedLock;
use Psr\Cache\CacheItemPoolInterface;

/**
 * A ticket is kept under the sha256 of its id, so a read of the cache does not hand out a usable id.
 */
final readonly class PasskeyTicketStore implements PasskeyTicketStoreInterface
{
    private const string KEY_PREFIX = 'ticket.';

    private const int ID_BYTES = 32;

    public function __construct(
        private CacheItemPoolInterface $cacheItemPool,
        private NamedLock $namedLock,
    ) {
    }

    public function issue(PasskeyTicket $ticket, int $ttlSeconds): string
    {
        $id = \sodium_bin2base64(\random_bytes(self::ID_BYTES), \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);

        $item = $this->cacheItemPool->getItem($this->key($id));
        $item->set([...\get_object_vars($ticket), 'purpose' => $ticket->purpose->value]);
        $item->expiresAfter($ttlSeconds);

        if (!$this->cacheItemPool->save($item)) {
            throw new TicketStorageException();
        }

        return $id;
    }

    public function find(#[\SensitiveParameter] string $id): ?PasskeyTicket
    {
        $item = $this->cacheItemPool->getItem($this->key($id));

        return $item->isHit() ? $this->hydrate($item->get()) : null;
    }

    public function take(#[\SensitiveParameter] string $id): ?PasskeyTicket
    {
        $key = $this->key($id);

        return $this->namedLock->run($key, function () use ($id, $key): ?PasskeyTicket {
            $ticket = $this->find($id);

            if (!$this->cacheItemPool->deleteItem($key)) {
                throw new TicketStorageException();
            }

            return $ticket;
        });
    }

    private function key(#[\SensitiveParameter] string $id): string
    {
        return self::KEY_PREFIX . \hash('sha256', $id);
    }

    private function hydrate(mixed $payload): ?PasskeyTicket
    {
        if (!\is_array($payload)) {
            return null;
        }

        $purpose = $this->text($payload, 'purpose');
        $purpose = null === $purpose ? null : PasskeyTicketPurpose::tryFrom($purpose);
        $group = $this->text($payload, 'group');
        $area = $this->text($payload, 'area');

        if (null === $purpose || null === $group || null === $area) {
            return null;
        }

        return new PasskeyTicket(
            $purpose,
            $group,
            $this->text($payload, 'accountId'),
            $area,
            $this->text($payload, 'options'),
            $this->text($payload, 'passkeyId'),
            $this->text($payload, 'proof'),
            $this->text($payload, 'generation'),
        );
    }

    /**
     * @param array<mixed> $payload
     */
    private function text(array $payload, string $key): ?string
    {
        $value = $payload[$key] ?? null;

        return \is_string($value) ? $value : null;
    }
}
