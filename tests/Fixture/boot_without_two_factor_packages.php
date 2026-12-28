<?php

declare(strict_types=1);

/**
 * An application that did not install the optional packages.
 */

use Composer\Autoload\ClassLoader;
use Pierotto\AccountSecurity\Tests\TestKernel;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Filesystem\Filesystem;

$loader = require \dirname(__DIR__, 2) . '/vendor/autoload.php';
\assert($loader instanceof ClassLoader);

$loader->unregister();
\spl_autoload_register(static function (string $class) use ($loader): void {
    if (!\str_starts_with($class, 'Scheb\\') && !\str_starts_with($class, 'Symfony\\Component\\RateLimiter\\')) {
        $loader->loadClass($class);
    }
});

$isEnabled = \in_array('enabled', (array) ($_SERVER['argv'] ?? []), true);
$kernel = new TestKernel(['passkey' => TestKernel::PASSKEY] + ($isEnabled ? ['two_factor' => TestKernel::TWO_FACTOR] : []));
// A cached container would skip the build this script is about.
new Filesystem()->remove($kernel->getCacheDir());

try {
    $kernel->boot();
    echo 'booted';
} catch (InvalidConfigurationException $e) {
    echo $e->getMessage();
}
