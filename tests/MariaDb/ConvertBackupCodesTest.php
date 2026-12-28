<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Tests\MariaDb;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use PHPUnit\Framework\Attributes\Group;
use Pierotto\AccountSecurity\Tests\Double\ConvertBackupCodes;
use Pierotto\AccountSecurity\Tests\SignInKernel;
use Pierotto\AccountSecurity\Tests\TestKernel;
use Pierotto\AccountSecurity\Tests\TwoFactorTestCase;
use Pierotto\AccountSecurity\TwoFactor\Domain\BackupCode\HmacBackupCodeHasher;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

#[Group('two-factor')]
final class ConvertBackupCodesTest extends TwoFactorTestCase
{
    use RunsAtOnce;

    private HmacBackupCodeHasher $hasher;

    protected function setUp(): void
    {
        parent::setUp();

        $this->hasher = $this->get(HmacBackupCodeHasher::class);
        $this->execute('DROP TABLE IF EXISTS user, doctrine_migration_versions');
        $this->execute("CREATE TABLE user (id INT NOT NULL PRIMARY KEY, backup_codes JSON NOT NULL DEFAULT '[]')");
        $this->execute('INSERT INTO user VALUES (1, ?), (2, ?)', [$this->sha256('abcde23456', 'fghjk23456'), '[]']);
    }

    protected function tearDown(): void
    {
        if (isset($this->kernel)) {
            $this->execute('DROP TABLE IF EXISTS user, doctrine_migration_versions');
        }

        parent::tearDown();
    }

    protected function createKernel(): TestKernel
    {
        return new SignInKernel(['two_factor' => TestKernel::TWO_FACTOR], self::getDatabaseUrl());
    }

    public function testAMigrationRunAgainChangesNothing(): void
    {
        $this->migrate();
        self::assertSame([$this->hasher->hash('abcde23456'), $this->hasher->hash('fghjk23456')], $this->findHashes(1));
        self::assertSame([], $this->findHashes(2));

        // The previous version issued new codes before the switch.
        $this->execute('INSERT INTO user VALUES (3, ?)', [$this->sha256('mnpqr23456')]);
        // Doctrine runs a migration once, the next release has another one like it.
        $this->execute('DELETE FROM doctrine_migration_versions');
        $this->migrate();

        self::assertSame([$this->hasher->hash('abcde23456'), $this->hasher->hash('fghjk23456')], $this->findHashes(1));
        self::assertSame([$this->hasher->hash('mnpqr23456')], $this->findHashes(3));
    }

    public function testADryRunConvertsNothing(): void
    {
        $this->migrate(isDryRun: true);

        self::assertSame([\hash('sha256', 'abcde23456'), \hash('sha256', 'fghjk23456')], $this->findHashes(1));
    }

    public function testACodeThePreviousVersionSpendsMeanwhileDoesNotComeBack(): void
    {
        $previousVersion = DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql'])->parse(self::getDatabaseUrl()));
        $previousVersion->beginTransaction();
        $previousVersion->executeQuery('SELECT * FROM user WHERE id = 1 FOR UPDATE');

        $finish = $this->startAtOnce([['convert']]);
        $this->waitForALock();
        $previousVersion->executeStatement('UPDATE user SET backup_codes = ? WHERE id = 1', [$this->sha256('fghjk23456')]);
        $previousVersion->commit();

        self::assertSame(['convert done'], $finish());
        self::assertSame([$this->hasher->hash('fghjk23456')], $this->findHashes(1));
    }

    private function migrate(bool $isDryRun = false): void
    {
        $tester = new CommandTester(new Application($this->createKernel())->find('doctrine:migrations:execute'));

        self::assertSame(0, $tester->execute(['versions' => [ConvertBackupCodes::class], '--up' => true, '--dry-run' => $isDryRun], ['interactive' => false]), $tester->getDisplay());
    }

    private function waitForALock(): void
    {
        for ($i = 0; $i < 100; ++$i) {
            if (false !== $this->get(Connection::class)->fetchOne("SELECT trx_id FROM information_schema.innodb_trx WHERE trx_state = 'LOCK WAIT'")) {
                return;
            }
            \usleep(100_000);
        }

        self::fail('The migration does not wait for the previous version.');
    }

    private function sha256(string ...$codes): string
    {
        return \json_encode(\array_map(static fn (string $code): string => \hash('sha256', $code), $codes), \JSON_THROW_ON_ERROR);
    }

    private function findHashes(int $id): mixed
    {
        $hashes = $this->get(Connection::class)->fetchOne('SELECT backup_codes FROM user WHERE id = ?', [$id]);
        self::assertIsString($hashes);

        return \json_decode($hashes, true, flags: \JSON_THROW_ON_ERROR);
    }

    /**
     * @param list<string> $parameters
     */
    private function execute(string $sql, array $parameters = []): void
    {
        $this->get(Connection::class)->executeStatement($sql, $parameters);
    }
}
