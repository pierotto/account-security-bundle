<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Tests\Double;

use Doctrine\ORM\EntityManagerInterface;
use Pierotto\AccountSecurity\Tests\Entity\TwoFactorMember;
use Pierotto\AccountSecurity\Tests\TestKernel;
use Pierotto\AccountSecurity\TwoFactor\Application\TwoFactorCodeVerifier;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Runs in a process of its own, see tests/MariaDb/worker.php.
 */
final readonly class ConcurrentTwoFactorRequest
{
    private TwoFactorMember $member;

    private TwoFactorCodeVerifier $verifier;

    /**
     * @param array<string, mixed> $config of the bundle
     */
    public function __construct(array $config, string $databaseUrl)
    {
        $kernel = new TestKernel($config, $databaseUrl);
        $kernel->boot();
        $container = $kernel->getContainer()->get('test.service_container');
        \assert($container instanceof ContainerInterface);
        $verifier = $container->get(TwoFactorCodeVerifier::class);
        \assert($verifier instanceof TwoFactorCodeVerifier);
        $this->verifier = $verifier;
        $entityManager = $container->get(EntityManagerInterface::class);
        \assert($entityManager instanceof EntityManagerInterface);
        $member = $entityManager->getRepository(TwoFactorMember::class)->findOneBy([]);
        \assert($member instanceof TwoFactorMember);
        $this->member = $member;
    }

    /**
     * @param list<string> $arguments the code
     *
     * @return iterable<string> "done" or the class of the exception
     */
    public function run(string $scenario, array $arguments): iterable
    {
        try {
            $this->verifier->verify($this->member, $arguments[0]);
            yield $scenario . ' done';
        } catch (\Throwable $exception) {
            yield $scenario . ' ' . $exception::class . ': ' . $exception->getMessage();
        }
    }
}
