<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Tests\TwoFactor;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Pierotto\AccountSecurity\TwoFactor\Domain\BackupCode\HmacBackupCodeHasher;
use Pierotto\AccountSecurity\TwoFactor\Domain\Exception\InvalidBackupCodeHashException;
use Pierotto\AccountSecurity\TwoFactor\Domain\Exception\InvalidBackupCodeKeyException;

#[Group('two-factor')]
final class HmacBackupCodeHasherTest extends TestCase
{
    private const string KEY = '0123456789abcdef0123456789abcdef';

    #[TestWith([''])]
    #[TestWith(['0123456789abcdef0123456789abcde'])]
    public function testRefusesAnEmptyOrShortKey(string $key): void
    {
        $this->expectException(InvalidBackupCodeKeyException::class);

        new HmacBackupCodeHasher($key);
    }

    /**
     * Stored codes depend on it, a change would end them all.
     */
    public function testTheHashStaysTheSame(): void
    {
        $key = \hash_hkdf('sha256', self::KEY, info: 'account-security backup codes');

        self::assertSame(
            'hmac:' . \hash_hmac('sha256', \hash('sha256', 'abcde23456'), $key),
            new HmacBackupCodeHasher(self::KEY)->hash('abcde23456'),
        );
    }

    #[TestWith(['ABCDE23456'])]
    #[TestWith([' abcde-23456 '])]
    #[TestWith(["abc de\u{a0}234 56"])]
    public function testTheCodeMayBeTypedLoosely(string $typed): void
    {
        $hasher = new HmacBackupCodeHasher(self::KEY);

        self::assertSame($hasher->hash('abcde23456'), $hasher->hash($typed));
    }

    public function testTheHashDependsOnTheKey(): void
    {
        self::assertNotSame(new HmacBackupCodeHasher(self::KEY)->hash('abcde23456'), new HmacBackupCodeHasher(self::KEY . 'x')->hash('abcde23456'));
    }

    public function testConvertsASha256OnceIntoTheHashOfTheSameCode(): void
    {
        $hasher = new HmacBackupCodeHasher(self::KEY);

        $converted = $hasher->convertSha256([\hash('sha256', 'abcde23456'), \hash('sha256', 'fghjk23456')]);

        self::assertSame([$hasher->hash('abcde23456'), $hasher->hash('fghjk23456')], $converted);
        self::assertSame($converted, $hasher->convertSha256($converted));
        self::assertSame([], $hasher->convertSha256([]));
    }

    #[TestWith(['abcde23456'])]
    #[TestWith([''])]
    #[TestWith(['hmac:'])]
    public function testDoesNotConvertWhatIsNotAHash(string $value): void
    {
        $this->expectException(InvalidBackupCodeHashException::class);

        new HmacBackupCodeHasher(self::KEY)->convertSha256([$value]);
    }
}
