<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Tests\Double;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Pierotto\AccountSecurity\TwoFactor\Domain\BackupCode\HmacBackupCodeHasher;
use Psr\Log\LoggerInterface;

final class ConvertBackupCodes extends AbstractMigration
{
    public function __construct(
        Connection $connection,
        LoggerInterface $logger,
        private readonly HmacBackupCodeHasher $hasher,
    ) {
        parent::__construct($connection, $logger);
    }

    public function up(Schema $schema): void
    {
        // The lock is needed: the previous version still runs, and a code it spends meanwhile would come back.
        /** @var array<int, string> $codesById */
        $codesById = $this->connection->fetchAllKeyValue('SELECT id, backup_codes FROM user WHERE JSON_LENGTH(backup_codes) > 0 FOR UPDATE');

        foreach ($codesById as $id => $codes) {
            /** @var list<string> $hashes */
            $hashes = \json_decode($codes, true, flags: \JSON_THROW_ON_ERROR);
            $converted = $this->hasher->convertSha256($hashes);
            // Not by the connection, a dry run would save it.
            $this->addSql('UPDATE user SET backup_codes = ? WHERE id = ?', [\json_encode($converted, \JSON_THROW_ON_ERROR), $id]);
        }
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException();
    }
}
