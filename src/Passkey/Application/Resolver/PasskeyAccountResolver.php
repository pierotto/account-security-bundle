<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Passkey\Application\Resolver;

use Pierotto\AccountSecurity\Passkey\Domain\Exception\PasskeyAccountRefusedException;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\UnknownAccountGroupException;
use Pierotto\AccountSecurity\Passkey\Domain\Model\PasskeyAccountInterface;
use Pierotto\AccountSecurity\Passkey\Domain\Provider\PasskeyAccountProviderInterface;
use Pierotto\AccountSecurity\Shared\Domain\ValueObject\AccountId;

final readonly class PasskeyAccountResolver
{
    /**
     * @param iterable<PasskeyAccountProviderInterface> $providers
     */
    public function __construct(
        private iterable $providers,
    ) {
    }

    /**
     * @throws PasskeyAccountRefusedException
     * @throws UnknownAccountGroupException
     */
    public function find(AccountId $accountId): ?PasskeyAccountInterface
    {
        return $this->providerOf($accountId->group)->find($accountId->id);
    }

    /**
     * @throws UnknownAccountGroupException
     */
    public function providerOf(string $group): PasskeyAccountProviderInterface
    {
        return $this->findProviderOf($group) ?? throw new UnknownAccountGroupException($group);
    }

    public function findProviderOf(string $group): ?PasskeyAccountProviderInterface
    {
        foreach ($this->providers as $provider) {
            if ($group === $provider->group()) {
                return $provider;
            }
        }

        return null;
    }
}
