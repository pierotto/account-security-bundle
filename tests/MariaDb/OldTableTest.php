<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Tests\MariaDb;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use PHPUnit\Framework\Attributes\DataProvider;
use Pierotto\AccountSecurity\Passkey\Application\Dto\PasskeyAnswer;
use Pierotto\AccountSecurity\Passkey\Application\UseCase\SignInWithPasskeyUseCase;
use Pierotto\AccountSecurity\Passkey\Application\UseCase\StartPasskeySignInUseCase;
use Pierotto\AccountSecurity\Passkey\Domain\Repository\PasskeyRepositoryInterface;
use Pierotto\AccountSecurity\Tests\PasskeyTestCase;
use Symfony\Component\Uid\AbstractUid;
use Symfony\Component\Uid\Ulid;
use Symfony\Component\Uid\UuidV7;

/**
 * Runs the queries of README.md, so what it advises is what was tested.
 */
final class OldTableTest extends PasskeyTestCase
{
    private const string SHARED_COLUMNS = <<<'SQL'
        user_handle VARCHAR(43) CHARACTER SET ascii NOT NULL COLLATE ascii_bin,
        credential_id VARCHAR(1364) CHARACTER SET ascii NOT NULL COLLATE ascii_bin,
        credential LONGTEXT NOT NULL, name VARCHAR(100) NOT NULL,
        last_used_at DATETIME DEFAULT NULL, created_at DATETIME DEFAULT NULL, updated_at DATETIME DEFAULT NULL,
        UNIQUE INDEX uniq_passkeys_credential_id (credential_id)
        SQL;

    private const string OWNER_BY_GROUP_AND_NUMBER = 'id';

    private const string OWNER_BY_FOREIGN_KEY = 'uuid';

    protected function tearDown(): void
    {
        if (isset($this->kernel)) {
            $this->dropOldTables();
        }

        parent::tearDown();
    }

    #[DataProvider('shapes')]
    public function testACopiedPasskeySignsIn(string $idColumn): void
    {
        $member = $this->createMember();
        $device = $this->createDevice();
        $this->register($member, $device);
        $this->createOldTable($idColumn);
        $id = $this->moveToOldTable($idColumn);

        $this->execute($this->getCopyQuery($idColumn));
        // A second run changes nothing.
        $this->execute($this->getCopyQuery($idColumn));

        $options = $this->get(StartPasskeySignInUseCase::class)->execute('member');
        $signIn = $this->get(SignInWithPasskeyUseCase::class)->execute(new PasskeyAnswer($options->ticket, $device->sign($options->options)), 'member');

        self::assertSame('1', $signIn->account->getAccountId()->id);
        self::assertSame($id->toRfc4122(), $signIn->passkeyId);
        self::assertSame('Phone', $this->get(PasskeyRepositoryInterface::class)->findOneOf($member->getAccountId(), (string) $id)?->getName());
    }

    #[DataProvider('shapes')]
    public function testCatchingUpFollowsWhatHappenedDuringTheDeploy(string $idColumn): void
    {
        $member = $this->createMember();
        $this->createOldTable($idColumn);
        $connection = $this->get(Connection::class);

        $this->insertOld($idColumn, 'kept', '2027-01-01 08:00:00');
        $this->insertOld($idColumn, 'removed by the old version', '2027-01-01 08:00:00');
        $this->insertOld($idColumn, 'removed by the old version, without a date', null);
        $this->insertOld($idColumn, 'removed by the new version', '2027-01-01 08:00:00');
        $this->execute($this->getCopyQuery($idColumn));
        $this->insertOld($idColumn, 'added by the old version', '2027-01-15 10:01:00');
        $connection->executeStatement("DELETE FROM passkeys WHERE name LIKE 'removed by the old version%'");
        // The switch.
        $connection->executeStatement("DELETE FROM account_passkeys WHERE name = 'removed by the new version'");
        $this->insertNew('added by the new version', '2027-01-15 10:00:30');

        [$variables, $delete] = \explode(";\n", $this->getQueries()[2]);
        $this->execute($variables);
        $this->execute(\str_replace(['source.id = target.id', 'source.id IS'], ["source.{$idColumn} = target.id", "source.{$idColumn} IS"], $delete));
        $this->execute(\rtrim($this->getCopyQuery($idColumn), ";\n") . ' AND source.created_at >= @copy_started_at');

        self::assertSame(['kept', 'added by the new version', 'added by the old version'], $this->findNames($member));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function shapes(): iterable
    {
        yield 'the owner is a group and a number' => [self::OWNER_BY_GROUP_AND_NUMBER];
        yield 'the owner is a foreign key' => [self::OWNER_BY_FOREIGN_KEY];
    }

    /**
     * @return list<string>
     */
    private function getQueries(): array
    {
        $readme = \file_get_contents(\dirname(__DIR__, 2) . '/README.md');
        self::assertIsString($readme);
        \preg_match_all('/^```sql\n(.+?)^```$/ms', $readme, $matches);
        self::assertCount(3, $matches[1]);

        return $matches[1];
    }

    private function getCopyQuery(string $idColumn): string
    {
        return self::OWNER_BY_GROUP_AND_NUMBER === $idColumn
            ? $this->getQueries()[0]
            : \str_replace("'user'", "'member'", $this->getQueries()[1]);
    }

    private function execute(string $query): void
    {
        $this->get(Connection::class)->executeStatement($query);
    }

    private function createOldTable(string $idColumn): void
    {
        $this->dropOldTables();
        if (self::OWNER_BY_GROUP_AND_NUMBER === $idColumn) {
            $this->execute('CREATE TABLE passkeys (id BINARY(16) NOT NULL PRIMARY KEY, section VARCHAR(20) NOT NULL, user_id INT NOT NULL, ' . self::SHARED_COLUMNS . ', INDEX (section, user_id)) DEFAULT CHARACTER SET utf8mb4');

            return;
        }

        $this->execute('CREATE TABLE users (id INT NOT NULL PRIMARY KEY)');
        $this->execute('INSERT INTO users VALUES (1)');
        $this->execute('CREATE TABLE passkeys (uuid BINARY(16) NOT NULL PRIMARY KEY, user_id INT NOT NULL, ' . self::SHARED_COLUMNS . ', FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE) DEFAULT CHARACTER SET utf8mb4');
    }

    private function dropOldTables(): void
    {
        $this->execute('DROP TABLE IF EXISTS passkeys');
        $this->execute('DROP TABLE IF EXISTS users');
    }

    private function moveToOldTable(string $idColumn): AbstractUid
    {
        $connection = $this->get(Connection::class);
        $row = $connection->fetchAssociative('SELECT user_handle, credential_id, credential, name, created_at FROM account_passkeys');
        self::assertIsArray($row);
        $id = $this->insertOld($idColumn, 'Phone', '2027-01-01 08:00:00', $row);
        $connection->executeStatement('DELETE FROM account_passkeys');
        $this->findMember();

        return $id;
    }

    /**
     * @param array<string, mixed> $values
     */
    private function insertOld(string $idColumn, string $name, ?string $createdAt, array $values = []): AbstractUid
    {
        $id = self::OWNER_BY_GROUP_AND_NUMBER === $idColumn ? new Ulid() : new UuidV7();
        $owner = self::OWNER_BY_GROUP_AND_NUMBER === $idColumn ? ['section' => 'member', 'user_id' => 1] : ['user_id' => 1];
        $this->insert('passkeys', $idColumn, $id, [...$owner, 'name' => $name, 'created_at' => $createdAt, ...$values]);

        return $id;
    }

    private function insertNew(string $name, string $createdAt): void
    {
        $this->insert('account_passkeys', 'id', new UuidV7(), ['account_group' => 'member', 'account_id' => '1', 'name' => $name, 'created_at' => $createdAt]);
    }

    /**
     * @param array<string, mixed> $values
     */
    private function insert(string $table, string $idColumn, AbstractUid $id, array $values): void
    {
        $this->get(Connection::class)->insert(
            $table,
            [$idColumn => $id->toBinary(), 'user_handle' => 'handle', 'credential_id' => (string) $id, 'credential' => '{}', ...$values],
            [$idColumn => ParameterType::BINARY],
        );
    }
}
