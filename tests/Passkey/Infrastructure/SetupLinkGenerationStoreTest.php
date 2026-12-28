<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Tests\Passkey\Infrastructure;

use PHPUnit\Framework\TestCase;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\TicketStorageException;
use Pierotto\AccountSecurity\Passkey\Infrastructure\Cache\SetupLinkGenerationStore;
use Pierotto\AccountSecurity\Shared\Application\Lock\NamedLock;
use Pierotto\AccountSecurity\Shared\Domain\ValueObject\AccountId;
use Pierotto\AccountSecurity\Tests\Double\UnreliableCache;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

final class SetupLinkGenerationStoreTest extends TestCase
{
    private UnreliableCache $cache;

    private SetupLinkGenerationStore $store;

    private AccountId $accountId;

    protected function setUp(): void
    {
        $this->cache = new UnreliableCache();
        $this->store = new SetupLinkGenerationStore($this->cache, new NamedLock(new LockFactory(new InMemoryStore())));
        $this->accountId = new AccountId('member', '1');
    }

    public function testAGenerationIsSharedUntilItEnds(): void
    {
        $generation = $this->store->keep($this->accountId, 60);

        self::assertSame($generation, $this->store->keep($this->accountId, 60));
        self::assertTrue($this->store->isCurrent($this->accountId, $generation));
        self::assertFalse($this->store->isCurrent(new AccountId('member', '2'), $generation));

        $this->store->end($this->accountId);
        self::assertFalse($this->store->isCurrent($this->accountId, $generation));
        self::assertNotSame($generation, $this->store->keep($this->accountId, 60));
    }

    public function testKeepingAGenerationProlongsIt(): void
    {
        $this->store->keep($this->accountId, 1);
        $this->store->keep($this->accountId, 1000);

        self::assertGreaterThan(\microtime(true) + 1000, $this->cache->expiries[$this->key()]);
    }

    public function testAMissingExpiredOrBrokenGenerationIsNeverCurrent(): void
    {
        self::assertFalse($this->store->isCurrent($this->accountId, ''));

        $generation = $this->store->keep($this->accountId, 60);
        foreach (['', null, [$generation]] as $broken) {
            $this->save($broken, 60);
            self::assertFalse($this->store->isCurrent($this->accountId, ''));
            self::assertFalse($this->store->isCurrent($this->accountId, $generation));
        }

        $this->save($generation, 60);
        self::assertTrue($this->store->isCurrent($this->accountId, $generation));
        $this->save($generation, -1);
        self::assertFalse($this->store->isCurrent($this->accountId, $generation));
    }

    public function testAFailureOfTheCacheIsNotSilent(): void
    {
        $this->cache->saves = false;
        $this->cache->deletes = false;
        $failures = 0;

        foreach ([fn () => $this->store->keep($this->accountId, 60), fn () => $this->store->end($this->accountId)] as $step) {
            try {
                $step();
            } catch (TicketStorageException) {
                ++$failures;
            }
        }

        self::assertSame(2, $failures);
    }

    private function save(mixed $value, int $ttlSeconds): void
    {
        $item = $this->cache->getItem($this->key());
        $item->set($value);
        $item->expiresAfter($ttlSeconds);
        $this->cache->save($item);
    }

    private function key(): string
    {
        return 'generation.' . \hash('sha256', 'member 1');
    }
}
