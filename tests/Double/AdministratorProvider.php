<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Tests\Double;

use Pierotto\AccountSecurity\Passkey\Domain\Model\PasskeyAccountInterface;
use Pierotto\AccountSecurity\Passkey\Domain\Provider\PasskeyAccountProviderInterface;
use Pierotto\AccountSecurity\Passkey\Domain\ValueObject\PasskeyChange;

final class AdministratorProvider implements PasskeyAccountProviderInterface
{
    public const string GROUP = 'administrator';

    public function group(): string
    {
        return self::GROUP;
    }

    public function find(string $id): ?PasskeyAccountInterface
    {
        return \in_array($id, ['1', '2'], true) ? new Administrator($id) : null;
    }

    public function onPasskeyChange(PasskeyAccountInterface $account, PasskeyChange $change): void
    {
    }
}
