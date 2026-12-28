<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Tests\MariaDb;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Pierotto\AccountSecurity\Tests\Double\ConvertBackupCodes;
use Pierotto\AccountSecurity\Tests\Double\PausingBackupCodeHasher;
use Pierotto\AccountSecurity\Tests\Double\Sha256BackupCodeHasher;
use Pierotto\AccountSecurity\Tests\Entity\TwoFactorMember;
use Pierotto\AccountSecurity\Tests\SignInKernel;
use Pierotto\AccountSecurity\Tests\TestKernel;
use Pierotto\AccountSecurity\Tests\TwoFactorTestCase;
use Pierotto\AccountSecurity\TwoFactor\Application\TwoFactorCodeVerifier;
use Pierotto\AccountSecurity\TwoFactor\Domain\BackupCode\HmacBackupCodeHasher;
use Pierotto\AccountSecurity\TwoFactor\Domain\Exception\InvalidTwoFactorCodeException;
use Pierotto\AccountSecurity\TwoFactor\Domain\ValueObject\TwoFactorState;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * The two releases README.md advises: the first one accepts the old codes, the migration of the second
 * one converts them while the first one still runs.
 */
#[Group('two-factor')]
final class ConvertBackupCodesTest extends TwoFactorTestCase
{
    use RunsAtOnce;

    public const array FIRST_RELEASE = ['two_factor' => ['legacy_backup_code_hashers' => [Sha256BackupCodeHasher::class]] + TestKernel::TWO_FACTOR];

    private const int ROUNDS = 5;

    protected function setUp(): void
    {
        parent::setUp();

        $this->forgetMigration();
    }

    protected function createKernel(): TestKernel
    {
        return new SignInKernel(self::FIRST_RELEASE, self::getDatabaseUrl());
    }

    public function testEveryCodeWorksOnceBeforeTheConversionAndAfterIt(): void
    {
        $member = $this->createMemberWithOldCodes('abcde23456', 'fghjk23456', 'mnpqr23456');
        $this->verify($member, 'ABCDE-23456');
        $this->assertRefused($member, 'abcde23456');

        $this->migrate();

        $member = $this->reload($member);
        $this->assertRefused($member, 'abcde23456');
        $this->verify($member, 'FGHJK 23456');
        $this->assertRefused($member, 'fghjk23456');
        $this->verify($member, 'mnpqr23456');
        self::assertSame([], $this->findState($member)?->backupCodeHashes);
    }

    public function testConvertsOnlyWhatIsNotConvertedYet(): void
    {
        $hasher = $this->get(HmacBackupCodeHasher::class);
        $converted = [$hasher->hash('abcde23456'), $hasher->hash('fghjk23456')];
        $old = $this->createMemberWithOldCodes('abcde23456', 'fghjk23456');
        // Its codes were issued by the first release.
        $new = $this->createMember(['abcde23456', 'fghjk23456']);
        $none = $this->createMember();

        for ($run = 0; $run < 2; ++$run) {
            $this->forgetMigration();
            $this->migrate();

            self::assertSame($converted, $this->findState($old)?->backupCodeHashes);
            self::assertSame($converted, $this->findState($new)?->backupCodeHashes);
            self::assertSame([], $this->findState($none)?->backupCodeHashes);
        }
    }

    public function testADryRunConvertsNothing(): void
    {
        $member = $this->createMemberWithOldCodes('abcde23456');

        $this->migrate(isDryRun: true);

        self::assertSame([\hash('sha256', 'abcde23456')], $this->findState($member)?->backupCodeHashes);
    }

    public function testACodeBeingVerifiedWhenTheMigrationStartsDoesNotComeBack(): void
    {
        $this->kernel->shutdown();
        $this->kernel = new TestKernel(['two_factor' => ['legacy_backup_code_hashers' => [PausingBackupCodeHasher::class]] + TestKernel::TWO_FACTOR], self::getDatabaseUrl());
        $this->kernel->boot();
        $member = $this->createMemberWithOldCodes('abcde23456', 'fghjk23456');
        $finish = null;
        $this->get(PausingBackupCodeHasher::class)->pause = function () use (&$finish): void {
            $finish = $this->startAtOnce([['convert']]);
            $this->waitForALock();
        };

        $this->verify($member, 'abcde23456');

        self::assertInstanceOf(\Closure::class, $finish);
        self::assertSame(['convert done'], $finish());
        self::assertSame([$this->get(HmacBackupCodeHasher::class)->hash('fghjk23456')], $this->findState($member)?->backupCodeHashes);
        $this->assertRefused($this->reload($member), 'abcde23456');
    }

    public function testACodeVerifiedAtTheSameTimeAsTheMigrationWorksOnce(): void
    {
        $remaining = [$this->get(HmacBackupCodeHasher::class)->hash('fghjk23456')];

        for ($round = 0; $round < self::ROUNDS; ++$round) {
            $this->forgetMigration();
            $this->get(Connection::class)->executeStatement('DELETE FROM user');
            $member = $this->createMemberWithOldCodes('abcde23456', 'fghjk23456');

            $outcomes = $this->runAtOnce([['convert'], ...\array_fill(0, 3, ['first-release', 'abcde23456'])]);

            self::assertContains('convert done', $outcomes, \implode("\n", $outcomes));
            self::assertCount(1, \array_keys($outcomes, 'first-release done', true), \implode("\n", $outcomes));
            self::assertCount(2, \array_filter($outcomes, static fn (string $outcome): bool => \str_contains($outcome, InvalidTwoFactorCodeException::class)));
            self::assertSame($remaining, $this->findState($member)?->backupCodeHashes);
        }
    }

    private function createMemberWithOldCodes(string ...$codes): TwoFactorMember
    {
        $member = $this->createMember();
        $hashes = \array_map(static fn (string $code): string => \hash('sha256', $code), \array_values($codes));
        $member->setTwoFactorState(new TwoFactorState(self::SECRET, null, $hashes));
        $this->get(EntityManagerInterface::class)->flush();

        return $member;
    }

    private function verify(TwoFactorMember $member, string $code): void
    {
        $this->get(TwoFactorCodeVerifier::class)->verify($member, $code);
    }

    private function assertRefused(TwoFactorMember $member, string $code): void
    {
        self::catch(InvalidTwoFactorCodeException::class, fn () => $this->verify($member, $code));
    }

    private function reload(TwoFactorMember $member): TwoFactorMember
    {
        $entityManager = $this->get(EntityManagerInterface::class);
        $entityManager->clear();
        $reloaded = $entityManager->find(TwoFactorMember::class, $member->id);
        \assert($reloaded instanceof TwoFactorMember);

        return $reloaded;
    }

    private function migrate(bool $isDryRun = false): void
    {
        $tester = new CommandTester(new Application($this->createKernel())->find('doctrine:migrations:execute'));

        self::assertSame(0, $tester->execute(['versions' => [ConvertBackupCodes::class], '--up' => true, '--dry-run' => $isDryRun], ['interactive' => false]), $tester->getDisplay());
    }

    /**
     * Doctrine runs a migration only once.
     */
    private function forgetMigration(): void
    {
        $this->get(Connection::class)->executeStatement('DROP TABLE IF EXISTS doctrine_migration_versions');
    }

    private function waitForALock(): void
    {
        // Not the connection of the verification, which is in the middle of its transaction.
        $connection = DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql'])->parse(self::getDatabaseUrl()));
        for ($i = 0; $i < 100; ++$i) {
            if (false !== $connection->fetchOne("SELECT trx_id FROM information_schema.innodb_trx WHERE trx_state = 'LOCK WAIT'")) {
                return;
            }
            \usleep(100_000);
        }

        self::fail('The migration does not wait for the verification.');
    }
}
