<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Tests\Shared;

use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Pierotto\AccountSecurity\Shared\Domain\Exception\InvalidAccountIdException;
use Pierotto\AccountSecurity\Shared\Domain\ValueObject\AccountId;

final class AccountIdTest extends TestCase
{
    #[TestWith(['', '1'])]
    #[TestWith(['admin', ''])]
    #[TestWith(['admin', "1\n"])]
    #[TestWith(['admin', 'a b'])]
    #[TestWith(['admin', 'ž'])]
    #[TestWith(['a23456789012345678901234567890123', '1'])]
    #[TestWith(['admin', '12345678901234567890123456789012345678901234567890123456789012345'])]
    public function testRefusesWhatTheColumnsCannotHold(string $group, string $id): void
    {
        $this->expectException(InvalidAccountIdException::class);

        new AccountId($group, $id);
    }

    public function testIsEqualOnlyWithTheSameGroupAndId(): void
    {
        $accountId = new AccountId('admin', '1');

        self::assertTrue($accountId->equals(new AccountId('admin', '1')));
        self::assertFalse($accountId->equals(new AccountId('admin', '2')));
        self::assertFalse($accountId->equals(new AccountId('partner', '1')));
    }
}
