<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Passkey\Application\Resolver;

use Pierotto\AccountSecurity\Passkey\Domain\Model\PasskeyAccountInterface;
use Pierotto\AccountSecurity\Passkey\Domain\Provider\PasskeyAccountProviderInterface;
use Pierotto\AccountSecurity\Passkey\Domain\Provider\PasskeyNamesProviderInterface;
use Pierotto\AccountSecurity\Passkey\Domain\ValueObject\PasskeyNames;

final readonly class PasskeyNamesResolver
{
    /**
     * @param iterable<PasskeyAccountProviderInterface> $providers
     */
    public function __construct(
        private iterable $providers,
    ) {
    }

    public function namesOf(PasskeyAccountInterface $account): PasskeyNames
    {
        $group = $account->getAccountId()->group;
        foreach ($this->providers as $provider) {
            if ($provider instanceof PasskeyNamesProviderInterface && $group === $provider->group()) {
                return $provider->namesOf($account);
            }
        }

        return new PasskeyNames($account->getPasskeyUserName(), $account->getPasskeyDisplayName());
    }
}
