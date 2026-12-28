<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Passkey\Infrastructure\Cache;

use Pierotto\AccountSecurity\Passkey\Domain\Exception\TicketStorageException;
use Pierotto\AccountSecurity\Passkey\Domain\Store\SetupLinkGenerationStoreInterface;
use Pierotto\AccountSecurity\Shared\Application\Lock\NamedLock;
use Pierotto\AccountSecurity\Shared\Domain\ValueObject\AccountId;
use Psr\Cache\CacheItemPoolInterface;

final readonly class SetupLinkGenerationStore implements SetupLinkGenerationStoreInterface
{
    private const string KEY_PREFIX = 'generation.';

    private const int RANDOM_BYTES = 16;

    /** The link is saved a moment after its generation, which must not expire first. */
    private const int MARGIN_SECONDS = 60;

    public function __construct(
        private CacheItemPoolInterface $cacheItemPool,
        private NamedLock $namedLock,
    ) {
    }

    public function keep(AccountId $accountId, int $ttlSeconds): string
    {
        $key = $this->key($accountId);

        return $this->namedLock->run($key, function () use ($key, $ttlSeconds): string {
            $generation = $this->find($key) ?? \bin2hex(\random_bytes(self::RANDOM_BYTES));
            $item = $this->cacheItemPool->getItem($key);
            $item->set($generation);
            $item->expiresAfter($ttlSeconds + self::MARGIN_SECONDS);

            if (!$this->cacheItemPool->save($item)) {
                throw new TicketStorageException();
            }

            return $generation;
        });
    }

    public function isCurrent(AccountId $accountId, string $generation): bool
    {
        $current = $this->find($this->key($accountId));

        return null !== $current && \hash_equals($current, $generation);
    }

    public function end(AccountId $accountId): void
    {
        $key = $this->key($accountId);

        $this->namedLock->run($key, function () use ($key): void {
            if (!$this->cacheItemPool->deleteItem($key)) {
                throw new TicketStorageException();
            }
        });
    }

    private function find(string $key): ?string
    {
        $item = $this->cacheItemPool->getItem($key);
        $generation = $item->isHit() ? $item->get() : null;

        return \is_string($generation) && '' !== $generation ? $generation : null;
    }

    private function key(AccountId $accountId): string
    {
        return self::KEY_PREFIX . $accountId->hash();
    }
}
