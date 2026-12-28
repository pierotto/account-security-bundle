<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Tests\MariaDb;

trait RunsAtOnce
{
    /**
     * @param array<list<string>> $requests the scenario and its arguments
     *
     * @return list<string>
     */
    private function runAtOnce(array $requests): array
    {
        return $this->startAtOnce($requests)();
    }

    /**
     * @param array<list<string>> $requests the scenario and its arguments
     *
     * @return \Closure(): list<string> waits for them and returns how they ended
     */
    private function startAtOnce(array $requests): \Closure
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

        return static function () use ($processes): array {
            $outcomes = [];
            foreach ($processes as [$process, $pipes]) {
                $output = \trim((string) \stream_get_contents($pipes[1]));
                \proc_close($process);
                $outcomes = [...$outcomes, ...\explode("\n", $output)];
            }

            return $outcomes;
        };
    }
}
