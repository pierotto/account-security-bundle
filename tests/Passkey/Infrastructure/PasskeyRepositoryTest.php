<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Tests\Passkey\Infrastructure;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Pierotto\AccountSecurity\Passkey\Domain\Model\PasskeyInterface;
use Pierotto\AccountSecurity\Passkey\Domain\Repository\PasskeyRepositoryInterface;
use Pierotto\AccountSecurity\Shared\Domain\ValueObject\AccountId;
use Pierotto\AccountSecurity\Tests\Double\Administrator;
use Pierotto\AccountSecurity\Tests\PasskeyTestCase;
use Symfony\Component\Uid\Ulid;
use Symfony\Component\Uid\UuidV7;

final class PasskeyRepositoryTest extends PasskeyTestCase
{
    public function testAPasskeyWithAUlidIsReadAndFoundUnderBothFormsOfItsId(): void
    {
        $accountId = new AccountId('member', '1');

        for ($i = 0; $i < 200; ++$i) {
            $ulid = new Ulid();
            $this->insert($ulid->toBinary(), $accountId, (string) $i);

            $passkey = $this->getRepository()->findOneOf($accountId, $ulid->toBase32());

            self::assertNotNull($passkey);
            self::assertSame($ulid->toBase32(), $passkey->getId()->toBase32());
            self::assertSame($ulid->toRfc4122(), (string) $passkey->getId());
            self::assertSame($passkey, $this->getRepository()->findOneOf($accountId, $ulid->toRfc4122()));
        }
    }

    public function testUlidsAndUuidsAreOrderedTogetherByTheTimeTheyWereMade(): void
    {
        $accountId = new AccountId('member', '1');
        $times = \array_map(static fn (int $second): \DateTimeImmutable => new \DateTimeImmutable('2027-01-01 00:00:0' . $second), [1, 2, 3, 4]);
        $this->insert(UuidV7::fromString(UuidV7::generate($times[3]))->toBinary(), $accountId, 'fourth');
        $this->insert(Ulid::fromString(Ulid::generate($times[2]))->toBinary(), $accountId, 'third');
        $this->insert(UuidV7::fromString(UuidV7::generate($times[1]))->toBinary(), $accountId, 'second');
        $this->insert(Ulid::fromString(Ulid::generate($times[0]))->toBinary(), $accountId, 'first');

        $names = \array_map(static fn (PasskeyInterface $passkey): string => $passkey->getName(), $this->getRepository()->findAllOf($accountId));

        self::assertSame(['first', 'second', 'third', 'fourth'], $names);
    }

    public function testMalformedIdIsNotFound(): void
    {
        $accountId = $this->register(new Administrator('1'))->getAccountId();

        foreach (['', 'abc', '1', "' OR 1=1", \str_repeat('x', 16), \str_repeat('9', 1000)] as $id) {
            self::assertNull($this->getRepository()->findOneOf($accountId, $id));
        }
    }

    public function testPasskeysOfAnotherAccountOrGroupAreNotFound(): void
    {
        $passkey = $this->register(new Administrator('1'));
        $this->createMember();

        foreach ([new AccountId('administrator', '2'), new AccountId('member', '1')] as $other) {
            self::assertNull($this->getRepository()->findOneOf($other, (string) $passkey->getId()));
            self::assertSame([], $this->getRepository()->findAllOf($other));
            self::assertFalse($this->getRepository()->hasAny($other));
        }
        self::assertTrue($this->getRepository()->hasAny($passkey->getAccountId()));
    }

    private function insert(string $id, AccountId $accountId, string $name): void
    {
        $this->get(Connection::class)->insert('account_passkeys', [
            'id' => $id,
            'account_group' => $accountId->group,
            'account_id' => $accountId->id,
            'user_handle' => 'handle',
            'credential_id' => 'credential-' . $name,
            'credential' => '{}',
            'name' => $name,
        ], ['id' => ParameterType::BINARY]);
    }

    private function getRepository(): PasskeyRepositoryInterface
    {
        return $this->get(PasskeyRepositoryInterface::class);
    }
}
