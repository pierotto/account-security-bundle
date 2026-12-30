<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Passkey\Application\Resolver;

use Pierotto\AccountSecurity\Passkey\Domain\Model\PasskeyAccountInterface;
use Pierotto\AccountSecurity\Passkey\Domain\Provider\PasskeyNamesProviderInterface;
use Pierotto\AccountSecurity\Passkey\Domain\ValueObject\PasskeyNames;

final readonly class PasskeyNamesResolver
{
    public function __construct(
        private PasskeyAccountResolver $passkeyAccountResolver,
    ) {
    }

    public function namesOf(PasskeyAccountInterface $account): PasskeyNames
    {
        $provider = $this->passkeyAccountResolver->findProviderOf($account->getAccountId()->group);

        return $provider instanceof PasskeyNamesProviderInterface
            ? $provider->namesOf($account)
            : new PasskeyNames($account->getPasskeyUserName(), $account->getPasskeyDisplayName());
    }
}
