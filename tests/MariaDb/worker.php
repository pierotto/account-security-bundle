<?php

declare(strict_types=1);

/**
 * One request of many. Waits for a line on the standard input, so that all of them start at once, and
 * prints how each step ended.
 */

use Pierotto\AccountSecurity\Tests\Double\ConcurrentConversion;
use Pierotto\AccountSecurity\Tests\Double\ConcurrentRequest;
use Pierotto\AccountSecurity\Tests\Double\ConcurrentTwoFactorRequest;
use Pierotto\AccountSecurity\Tests\MariaDb\ConvertBackupCodesTest;
use Pierotto\AccountSecurity\Tests\MariaDb\TwoFactorConcurrencyTest;

require \dirname(__DIR__, 2) . '/vendor/autoload.php';

$input = $_SERVER['argv'] ?? null;
\assert(\is_array($input));
[, $databaseUrl, $scenario, $arguments] = $input;
\assert(\is_string($databaseUrl) && \is_string($scenario) && \is_string($arguments));
$decoded = \json_decode($arguments, true, flags: \JSON_THROW_ON_ERROR);
\assert(\is_array($decoded));
$request = match ($scenario) {
    'two-factor' => new ConcurrentTwoFactorRequest(TwoFactorConcurrencyTest::CONFIG, $databaseUrl),
    'first-release' => new ConcurrentTwoFactorRequest(ConvertBackupCodesTest::FIRST_RELEASE, $databaseUrl),
    'convert' => new ConcurrentConversion($databaseUrl),
    default => new ConcurrentRequest($databaseUrl),
};

echo "ready\n";
\fgets(\STDIN);

foreach ($request->run($scenario, \array_values(\array_filter($decoded, \is_string(...)))) as $outcome) {
    echo $outcome, "\n";
}
