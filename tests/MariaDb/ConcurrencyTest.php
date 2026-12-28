<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Tests\MariaDb;

use PHPUnit\Framework\Attributes\DataProvider;
use Pierotto\AccountSecurity\Passkey\Application\Resolver\PasskeyAccountResolver;
use Pierotto\AccountSecurity\Passkey\Application\UseCase\IssuePasskeySetupLinkUseCase;
use Pierotto\AccountSecurity\Passkey\Application\UseCase\StartPasskeySetupUseCase;
use Pierotto\AccountSecurity\Passkey\Application\UseCase\StartPasskeySignInUseCase;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\LastPasskeyException;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\PasskeyNotFoundException;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\PasskeySetupLinkGoneException;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\PasskeySignInRefusedException;
use Pierotto\AccountSecurity\Passkey\Domain\Model\PasskeyAccountInterface;
use Pierotto\AccountSecurity\Passkey\Domain\Model\PasskeyInterface;
use Pierotto\AccountSecurity\Passkey\Domain\Repository\PasskeyRepositoryInterface;
use Pierotto\AccountSecurity\Tests\Double\Administrator;
use Pierotto\AccountSecurity\Tests\PasskeyTestCase;
use Pierotto\AccountSecurity\Tests\TestKernel;

/**
 * Real requests at once, each in a process and on a connection of its own.
 */
final class ConcurrencyTest extends PasskeyTestCase
{
    private const int ROUNDS = 5;

    protected function createKernel(): TestKernel
    {
        return new TestKernel(databaseUrl: self::getDatabaseUrl(), isTicketCacheShared: true);
    }

    /**
     * @param \Closure(self): PasskeyAccountInterface $createAccount
     */
    #[DataProvider('accounts')]
    public function testOneOfTheLastTwoPasskeysStays(\Closure $createAccount): void
    {
        $account = $createAccount($this);
        $this->register($account);

        for ($round = 0; $round < self::ROUNDS; ++$round) {
            $account = $this->reload($account);
            $this->register($account);
            [$group, $id] = [$account->getAccountId()->group, $account->getAccountId()->id];
            $requests = \array_map(
                static fn (PasskeyInterface $passkey): array => ['remove', $group, $id, (string) $passkey->getId()],
                $this->get(PasskeyRepositoryInterface::class)->findAllOf($account->getAccountId()),
            );
            self::assertCount(2, $requests);

            $this->assertOneDone(LastPasskeyException::class, $this->runAtOnce($requests));
            self::assertCount(1, $this->findNames($account));
        }
    }

    #[DataProvider('accounts')]
    public function testATicketSignsInOnce(\Closure $createAccount): void
    {
        $account = $createAccount($this);
        \assert($account instanceof PasskeyAccountInterface);
        $device = $this->createDevice();
        $this->register($account, $device);
        $group = $account->getAccountId()->group;

        for ($round = 0; $round < self::ROUNDS; ++$round) {
            $options = $this->get(StartPasskeySignInUseCase::class)->execute($group);
            $request = ['sign-in', $options->ticket, $device->sign($options->options), $group];

            $this->assertOneDone(PasskeySignInRefusedException::class, $this->runAtOnce([$request, $request, $request]));
        }
    }

    #[DataProvider('accounts')]
    public function testALinkSetsUpOnePasskey(\Closure $createAccount): void
    {
        $account = $createAccount($this);
        \assert($account instanceof PasskeyAccountInterface);
        $group = $account->getAccountId()->group;

        for ($round = 0; $round < self::ROUNDS; ++$round) {
            $account = $this->reload($account);
            $link = $this->get(IssuePasskeySetupLinkUseCase::class)->execute($account)->link;
            $requests = [];
            foreach (['First', 'Second', 'Third'] as $name) {
                $options = $this->get(StartPasskeySetupUseCase::class)->execute($link, $group);
                $requests[] = ['setup', $link, $group, $options->ticket, $this->createDevice()->register($options->options), $name];
            }

            $this->assertOneDone(PasskeySetupLinkGoneException::class, $this->runAtOnce($requests));
            self::assertCount(1, $this->findNames($account));
        }
    }

    /**
     * @return iterable<string, array{\Closure(self): PasskeyAccountInterface}>
     */
    public static function accounts(): iterable
    {
        yield 'in the database' => [static fn (self $test): PasskeyAccountInterface => $test->createMember()];
        yield 'outside the database' => [static fn (): PasskeyAccountInterface => new Administrator('1')];
    }

    public function testNeighbouringAccountsWithoutAPasskeySetUpTheirFirstOnesAtOnce(): void
    {
        for ($round = 0; $round < 3 * self::ROUNDS; ++$round) {
            $requests = [];
            foreach ([1, 2, 3, 4] as $number) {
                // New ones every time, so that nothing is in the index between them.
                $account = $this->createMember(10 * $round + $number);
                $link = $this->get(IssuePasskeySetupLinkUseCase::class)->execute($account)->link;
                $options = $this->get(StartPasskeySetupUseCase::class)->execute($link, 'member');
                $requests[] = ['setup', $link, 'member', $options->ticket, $this->createDevice()->register($options->options), 'First'];
            }

            self::assertSame(\array_fill(0, 4, '0 done'), $this->runAtOnce($requests));
        }
    }

    /**
     * Neighbouring accounts, some without a passkey, because the locks of MariaDB reach into the gaps
     * between their rows.
     */
    public function testChangesOfManyAccountsEndWithoutADeadlock(): void
    {
        $accounts = ['administrator/1', 'administrator/2'];
        foreach ([1, 2, 3] as $id) {
            $this->createMember($id);
            $accounts[] = 'member/' . $id;
        }

        $outcomes = $this->runAtOnce(\array_fill(0, 8, ['mix', '60', ...$accounts]));

        self::assertCount(8 * 60, $outcomes);
        $expected = [LastPasskeyException::class, PasskeyNotFoundException::class, PasskeySetupLinkGoneException::class, PasskeySignInRefusedException::class];
        $unexpected = \array_filter($outcomes, static fn (string $outcome): bool => !\str_ends_with($outcome, ' done')
            && !\array_any($expected, static fn (string $class): bool => \str_contains($outcome, $class)));
        self::assertSame([], \array_count_values($unexpected));
        foreach (['register', 'remove', 'setup', 'remove-all', 'sign-in'] as $step) {
            self::assertContains($step . ' done', $outcomes);
        }
    }

    private function reload(PasskeyAccountInterface $account): PasskeyAccountInterface
    {
        $reloaded = $this->get(PasskeyAccountResolver::class)->find($account->getAccountId());
        \assert(null !== $reloaded);

        return $reloaded;
    }

    /**
     * @param class-string<\Throwable> $refusal
     * @param list<string> $outcomes
     */
    private function assertOneDone(string $refusal, array $outcomes): void
    {
        $done = \array_filter($outcomes, static fn (string $outcome): bool => \str_ends_with($outcome, ' done'));
        $refused = \array_filter($outcomes, static fn (string $outcome): bool => \str_contains($outcome, $refusal));

        self::assertCount(1, $done, \implode("\n", $outcomes));
        self::assertCount(\count($outcomes) - 1, $refused, \implode("\n", $outcomes));
    }

    /**
     * @param array<list<string>> $requests the scenario and its arguments
     *
     * @return list<string>
     */
    private function runAtOnce(array $requests): array
    {
        $processes = [];
        foreach ($requests as $request) {
            $pipes = [];
            $process = \proc_open(
                [\PHP_BINARY, __DIR__ . '/worker.php', self::getDatabaseUrl(), $request[0], \json_encode(\array_slice($request, 1), \JSON_THROW_ON_ERROR)],
                [['pipe', 'r'], ['pipe', 'w'], \STDOUT],
                $pipes,
            );
            \assert(\is_resource($process));
            $processes[] = [$process, $pipes];
        }

        foreach ($processes as [, $pipes]) {
            self::assertSame("ready\n", \fgets($pipes[1]));
        }
        foreach ($processes as [, $pipes]) {
            \fwrite($pipes[0], "go\n");
        }

        $outcomes = [];
        foreach ($processes as [$process, $pipes]) {
            $output = \trim((string) \stream_get_contents($pipes[1]));
            \proc_close($process);
            $outcomes = [...$outcomes, ...\explode("\n", $output)];
        }

        return $outcomes;
    }
}
