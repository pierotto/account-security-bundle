<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Tests\Double;

use Pierotto\AccountSecurity\Passkey\Application\Dto\NewPasskey;
use Pierotto\AccountSecurity\Passkey\Application\Dto\PasskeyAnswer;
use Pierotto\AccountSecurity\Passkey\Application\Resolver\PasskeyAccountResolver;
use Pierotto\AccountSecurity\Passkey\Application\UseCase\CompletePasskeySetupUseCase;
use Pierotto\AccountSecurity\Passkey\Application\UseCase\IssuePasskeySetupLinkUseCase;
use Pierotto\AccountSecurity\Passkey\Application\UseCase\RegisterPasskeyUseCase;
use Pierotto\AccountSecurity\Passkey\Application\UseCase\RemoveAllPasskeysUseCase;
use Pierotto\AccountSecurity\Passkey\Application\UseCase\RemovePasskeyUseCase;
use Pierotto\AccountSecurity\Passkey\Application\UseCase\SignInWithPasskeyUseCase;
use Pierotto\AccountSecurity\Passkey\Application\UseCase\StartPasskeyRegistrationUseCase;
use Pierotto\AccountSecurity\Passkey\Application\UseCase\StartPasskeySetupUseCase;
use Pierotto\AccountSecurity\Passkey\Application\UseCase\StartPasskeySignInUseCase;
use Pierotto\AccountSecurity\Passkey\Domain\Model\PasskeyAccountInterface;
use Pierotto\AccountSecurity\Passkey\Domain\Repository\PasskeyRepositoryInterface;
use Pierotto\AccountSecurity\Shared\Domain\ValueObject\AccountId;
use Pierotto\AccountSecurity\Testing\SoftwareAuthenticator;
use Pierotto\AccountSecurity\Tests\TestKernel;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Runs in a process of its own, see tests/MariaDb/worker.php.
 */
final class ConcurrentRequest
{
    private ContainerInterface $container;

    public function __construct(string $databaseUrl)
    {
        $kernel = new TestKernel(databaseUrl: $databaseUrl, isTicketCacheShared: true);
        $kernel->boot();
        $container = $kernel->getContainer()->get('test.service_container');
        \assert($container instanceof ContainerInterface);
        $this->container = $container;
    }

    /**
     * @param list<string> $arguments
     *
     * @return iterable<string> "done" or the class of the exception of each step
     */
    public function run(string $scenario, array $arguments): iterable
    {
        $steps = match ($scenario) {
            'remove' => [fn () => $this->remove(...$arguments)],
            'sign-in' => [fn () => $this->get(SignInWithPasskeyUseCase::class)->execute(new PasskeyAnswer($arguments[0], $arguments[1]), $arguments[2])],
            'setup' => [fn () => $this->get(CompletePasskeySetupUseCase::class)->execute($arguments[0], $arguments[1], new NewPasskey($arguments[2], $arguments[3], $arguments[4]))],
            'mix' => $this->mix((int) $arguments[0], \array_slice($arguments, 1)),
            default => throw new \LogicException('Unknown scenario.'),
        };

        foreach ($steps as $name => $step) {
            try {
                $step();
                yield $name . ' done';
            } catch (\Throwable $exception) {
                yield $name . ' ' . $exception::class . ': ' . $exception->getMessage();
            }
        }
    }

    /**
     * @param list<string> $accounts "group/id"
     *
     * @return iterable<string, \Closure(): mixed>
     */
    private function mix(int $count, array $accounts): iterable
    {
        $device = new SoftwareAuthenticator('https://www.example.com', 'example.com');

        for ($i = 0; $i < $count; ++$i) {
            [$group, $id] = \explode('/', $accounts[\random_int(0, \count($accounts) - 1)]);
            $step = \random_int(0, 9);
            yield match (true) {
                $step < 3 => 'register',
                $step < 6 => 'remove',
                $step < 7 => 'setup',
                $step < 8 => 'remove-all',
                default => 'sign-in',
            } => match (true) {
                $step < 3 => fn () => $this->register($device, $group, $id),
                $step < 6 => fn () => $this->removeAny($group, $id),
                $step < 7 => fn () => $this->setUp($device, $group, $id),
                $step < 8 => fn () => $this->get(RemoveAllPasskeysUseCase::class)->execute($this->findAccount($group, $id)),
                default => fn () => $this->registerAndSignIn($group, $id),
            };
        }
    }

    private function register(SoftwareAuthenticator $device, string $group, string $id): void
    {
        $account = $this->findAccount($group, $id);
        $options = $this->get(StartPasskeyRegistrationUseCase::class)->execute($account);
        $this->get(RegisterPasskeyUseCase::class)->execute($account, new NewPasskey($options->ticket, $device->register($options->options), 'Mix'));
    }

    private function registerAndSignIn(string $group, string $id): void
    {
        $device = new SoftwareAuthenticator('https://www.example.com', 'example.com');
        $this->register($device, $group, $id);
        $options = $this->get(StartPasskeySignInUseCase::class)->execute($group);
        $this->get(SignInWithPasskeyUseCase::class)->execute(new PasskeyAnswer($options->ticket, $device->sign($options->options)), $group);
    }

    private function setUp(SoftwareAuthenticator $device, string $group, string $id): void
    {
        $link = $this->get(IssuePasskeySetupLinkUseCase::class)->execute($this->findAccount($group, $id))->link;
        $options = $this->get(StartPasskeySetupUseCase::class)->execute($link, $group);
        $this->get(CompletePasskeySetupUseCase::class)->execute($link, $group, new NewPasskey($options->ticket, $device->register($options->options), 'Mix'));
    }

    private function removeAny(string $group, string $id): void
    {
        $passkeys = $this->get(PasskeyRepositoryInterface::class)->findAllOf(new AccountId($group, $id));
        if ([] !== $passkeys) {
            $this->remove($group, $id, (string) $passkeys[\array_rand($passkeys)]->getId());
        }
    }

    private function remove(string $group, string $id, string $passkeyId): void
    {
        $this->get(RemovePasskeyUseCase::class)->execute($this->findAccount($group, $id), $passkeyId);
    }

    private function findAccount(string $group, string $id): PasskeyAccountInterface
    {
        $account = $this->get(PasskeyAccountResolver::class)->find(new AccountId($group, $id));
        \assert(null !== $account);

        return $account;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function get(string $class): object
    {
        $service = $this->container->get($class);
        \assert($service instanceof $class);

        return $service;
    }
}
