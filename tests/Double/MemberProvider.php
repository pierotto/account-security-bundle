<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Tests\Double;

use Doctrine\ORM\EntityManagerInterface;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\PasskeyAccountRefusedException;
use Pierotto\AccountSecurity\Passkey\Domain\Model\PasskeyAccountInterface;
use Pierotto\AccountSecurity\Passkey\Domain\Provider\PasskeyAccountProviderInterface;
use Pierotto\AccountSecurity\Passkey\Domain\ValueObject\PasskeyChange;
use Pierotto\AccountSecurity\Tests\Entity\Member;

final class MemberProvider implements PasskeyAccountProviderInterface
{
    public const string GROUP = 'member';

    /** @var list<PasskeyChange> */
    public array $changes = [];

    public ?\Throwable $failure = null;

    public ?\Closure $beforeReturn = null;

    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    public function group(): string
    {
        return self::GROUP;
    }

    public function find(string $id): ?PasskeyAccountInterface
    {
        $member = $this->entityManager->find(Member::class, (int) $id);

        if (true === $member?->isBlocked) {
            throw new PasskeyAccountRefusedException(new \LogicException('Blocked.'));
        }

        return $member;
    }

    public function onPasskeyChange(PasskeyAccountInterface $account, PasskeyChange $change): void
    {
        \assert($account instanceof Member);
        ++$account->sessionVersion;
        $this->changes[] = $change;

        if (null !== $this->failure) {
            throw $this->failure;
        }

        if (null !== $this->beforeReturn) {
            ($this->beforeReturn)();
        }
    }
}
