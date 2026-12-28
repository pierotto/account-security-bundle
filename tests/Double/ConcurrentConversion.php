<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Tests\Double;

use Pierotto\AccountSecurity\Tests\MariaDb\ConvertBackupCodesTest;
use Pierotto\AccountSecurity\Tests\SignInKernel;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * The migration in a process of its own, see tests/MariaDb/worker.php.
 */
final readonly class ConcurrentConversion
{
    private CommandTester $command;

    public function __construct(string $databaseUrl)
    {
        $kernel = new SignInKernel(ConvertBackupCodesTest::FIRST_RELEASE, $databaseUrl);
        $this->command = new CommandTester(new Application($kernel)->find('doctrine:migrations:execute'));
    }

    /**
     * @param list<string> $arguments none
     *
     * @return iterable<string> "done" or the output of the command
     */
    public function run(string $scenario, array $arguments): iterable
    {
        $exitCode = $this->command->execute(['versions' => [ConvertBackupCodes::class], '--up' => true], ['interactive' => false]);

        yield $scenario . (0 === $exitCode ? ' done' : ' ' . \json_encode($this->command->getDisplay()));
    }
}
