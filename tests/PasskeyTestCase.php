<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Tests;

use Doctrine\ORM\EntityManagerInterface;
use Pierotto\AccountSecurity\Passkey\Application\Dto\NewPasskey;
use Pierotto\AccountSecurity\Passkey\Application\Dto\PasskeyAnswer;
use Pierotto\AccountSecurity\Passkey\Application\UseCase\ConfirmWithPasskeyUseCase;
use Pierotto\AccountSecurity\Passkey\Application\UseCase\RegisterPasskeyUseCase;
use Pierotto\AccountSecurity\Passkey\Application\UseCase\StartPasskeyConfirmationUseCase;
use Pierotto\AccountSecurity\Passkey\Application\UseCase\StartPasskeyRegistrationUseCase;
use Pierotto\AccountSecurity\Passkey\Domain\Model\PasskeyAccountInterface;
use Pierotto\AccountSecurity\Passkey\Domain\Model\PasskeyInterface;
use Pierotto\AccountSecurity\Passkey\Domain\Repository\PasskeyRepositoryInterface;
use Pierotto\AccountSecurity\Tests\Double\Json;
use Pierotto\AccountSecurity\Tests\Double\MemberProvider;
use Pierotto\AccountSecurity\Tests\Double\SoftwareAuthenticator;
use Pierotto\AccountSecurity\Tests\Double\UnreliableCache;
use Pierotto\AccountSecurity\Tests\Entity\Member;

abstract class PasskeyTestCase extends DatabaseTestCase
{
    protected function createMember(int $id = 1, bool $hasPassword = false): Member
    {
        $member = new Member($id);
        $member->hasPassword = $hasPassword;
        $entityManager = $this->get(EntityManagerInterface::class);
        $entityManager->persist($member);
        $entityManager->flush();

        return $member;
    }

    protected function createDevice(): SoftwareAuthenticator
    {
        return new SoftwareAuthenticator('https://www.example.com', 'example.com');
    }

    protected function register(PasskeyAccountInterface $account, ?SoftwareAuthenticator $device = null, string $name = 'Phone'): PasskeyInterface
    {
        $device ??= $this->createDevice();
        $options = $this->get(StartPasskeyRegistrationUseCase::class)->execute($account);

        return $this->get(RegisterPasskeyUseCase::class)->execute(
            $account,
            new NewPasskey($options->ticket, $device->register($options->options), $name),
        );
    }

    protected function confirm(PasskeyAccountInterface $account, SoftwareAuthenticator $device): string
    {
        $options = $this->get(StartPasskeyConfirmationUseCase::class)->execute($account);

        return $this->get(ConfirmWithPasskeyUseCase::class)->execute($account, new PasskeyAnswer($options->ticket, $device->sign($options->options)));
    }

    /**
     * What is really saved, not what the entity manager remembers.
     *
     * @return list<string> names
     */
    protected function findNames(PasskeyAccountInterface $account): array
    {
        $this->get(EntityManagerInterface::class)->clear();

        return \array_map(
            static fn (PasskeyInterface $passkey): string => $passkey->getName(),
            $this->get(PasskeyRepositoryInterface::class)->findAllOf($account->getAccountId()),
        );
    }

    protected static function assertUserNames(string $userName, string $displayName, string $options): void
    {
        self::assertSame([$userName, $displayName], [Json::get($options, 'user', 'name'), Json::get($options, 'user', 'displayName')]);
    }

    protected function findMember(int $id = 1): Member
    {
        $entityManager = $this->get(EntityManagerInterface::class);
        $entityManager->clear();
        $member = $entityManager->find(Member::class, $id);
        \assert($member instanceof Member);

        return $member;
    }

    protected function getProvider(): MemberProvider
    {
        return $this->get(MemberProvider::class);
    }

    protected function getCache(): UnreliableCache
    {
        return $this->get(UnreliableCache::class);
    }
}
