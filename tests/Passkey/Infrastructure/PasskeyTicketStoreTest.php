<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Tests\Passkey\Infrastructure;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Pierotto\AccountSecurity\Passkey\Domain\Enum\PasskeyTicketPurpose;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\TicketStorageException;
use Pierotto\AccountSecurity\Passkey\Domain\ValueObject\PasskeyTicket;
use Pierotto\AccountSecurity\Passkey\Infrastructure\Cache\PasskeyTicketStore;
use Pierotto\AccountSecurity\Shared\Application\Lock\NamedLock;
use Pierotto\AccountSecurity\Tests\Double\UnreliableCache;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

final class PasskeyTicketStoreTest extends TestCase
{
    private UnreliableCache $cache;

    private PasskeyTicketStore $store;

    protected function setUp(): void
    {
        $this->cache = new UnreliableCache();
        $this->store = new PasskeyTicketStore($this->cache, new NamedLock(new LockFactory(new InMemoryStore())));
    }

    public function testFindingATicketDoesNotSpendItAndTakingDoes(): void
    {
        $ticket = new PasskeyTicket(PasskeyTicketPurpose::Registration, 'member', '42', 'shop', '{"challenge":"abc"}', 'passkey', 'proof', 'generation');

        $id = $this->store->issue($ticket, 60);

        self::assertEquals($ticket, $this->store->find($id));
        self::assertEquals($ticket, $this->store->take($id));
        self::assertNull($this->store->find($id));
        self::assertNull($this->store->take($id));
    }

    public function testTheCacheDoesNotHoldAUsableId(): void
    {
        $id = $this->store->issue(new PasskeyTicket(PasskeyTicketPurpose::SignIn, 'member'), 60);

        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/', $id);
        self::assertStringNotContainsString($id, \serialize($this->cache->getValues()));
    }

    public function testUnknownOrHostileIdIsNull(): void
    {
        foreach (['unknown', '', '{}[]()/\\@:', \str_repeat('x', 10000), "a\0b"] as $id) {
            self::assertNull($this->store->find($id));
            self::assertNull($this->store->take($id));
        }
    }

    #[DataProvider('malformedPayloads')]
    public function testMalformedItemIsNull(mixed $payload): void
    {
        $id = 'malformed-id';
        $item = $this->cache->getItem('ticket.' . \hash('sha256', $id));
        $item->set($payload);
        $this->cache->save($item);

        self::assertNull($this->store->find($id));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function malformedPayloads(): iterable
    {
        yield 'string' => ['garbage'];
        yield 'empty array' => [[]];
        yield 'unknown purpose' => [['purpose' => 'nope', 'group' => 'member', 'area' => '']];
        yield 'purpose as array' => [['purpose' => [], 'group' => 'member', 'area' => '']];
        yield 'group as number' => [['purpose' => 'sign_in', 'group' => 1, 'area' => '']];
        yield 'area missing' => [['purpose' => 'sign_in', 'group' => 'member']];
    }

    public function testATicketThatCannotBeDeletedIsNotGivenOut(): void
    {
        $id = $this->store->issue(new PasskeyTicket(PasskeyTicketPurpose::SignIn, 'member'), 60);
        $this->cache->deletes = false;

        $this->expectException(TicketStorageException::class);

        $this->store->take($id);
    }

    public function testATicketThatWasNotSavedIsNotGivenOut(): void
    {
        $this->cache->saves = false;

        $this->expectException(TicketStorageException::class);

        $this->store->issue(new PasskeyTicket(PasskeyTicketPurpose::SignIn, 'member'), 60);
    }
}
