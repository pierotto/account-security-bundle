<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Tests\Passkey;

use PHPUnit\Framework\TestCase;

final class ReadmeTest extends TestCase
{
    public function testTheExampleOfNamesIsTheTestedMethod(): void
    {
        $code = \file_get_contents(\dirname(__DIR__) . '/Double/TranslatedNamesProvider.php');
        $readme = \file_get_contents(\dirname(__DIR__, 2) . '/README.md');
        self::assertIsString($code);
        self::assertIsString($readme);
        $start = \strpos($code, '    public function namesOf(');
        self::assertIsInt($start);
        $end = \strpos($code, "\n    }\n", $start);
        self::assertIsInt($end);

        self::assertStringContainsString(\substr($code, $start, $end - $start), $readme);
    }
}
