<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Tests\TwoFactor;

use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ReadmeTest extends TestCase
{
    /**
     * README.md advises exactly what the other tests run.
     */
    #[TestWith(['CodeTwoFactorProvider'])]
    #[TestWith(['ConvertBackupCodes'])]
    #[TestWith(['Sha256BackupCodeHasher'])]
    public function testTheExampleIsTheTestedClass(string $class): void
    {
        $code = \file_get_contents(\dirname(__DIR__) . "/Double/{$class}.php");
        $readme = \file_get_contents(\dirname(__DIR__, 2) . '/README.md');
        self::assertIsString($code);
        self::assertIsString($readme);
        $start = \strrpos($code, ";\n\n#[") ?: \strpos($code, ";\n\nfinal");
        self::assertIsInt($start);

        self::assertStringContainsString("```php\n" . \substr($code, $start + 3) . '```', $readme);
    }
}
