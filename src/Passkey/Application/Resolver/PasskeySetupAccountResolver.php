<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Passkey\Application\Resolver;

use Pierotto\AccountSecurity\Passkey\Application\Link\PasskeySetupLinks;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\PasskeyAccountRefusedException;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\PasskeySetupLinkGoneException;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\UnknownAccountGroupException;
use Pierotto\AccountSecurity\Passkey\Domain\Model\PasskeyAccountInterface;

final readonly class PasskeySetupAccountResolver
{
    public function __construct(
        private PasskeySetupLinks $passkeySetupLinks,
        private PasskeyAccountResolver $passkeyAccountResolver,
    ) {
    }

    /**
     * @throws PasskeySetupLinkGoneException
     * @throws UnknownAccountGroupException
     */
    public function resolve(#[\SensitiveParameter] string $link, string $group): PasskeyAccountInterface
    {
        $accountId = $this->passkeySetupLinks->findAccountId($link, $group) ?? throw new PasskeySetupLinkGoneException();

        try {
            return $this->passkeyAccountResolver->find($accountId) ?? throw new PasskeySetupLinkGoneException();
        } catch (PasskeyAccountRefusedException $e) {
            throw new PasskeySetupLinkGoneException($e->getPrevious() ?? $e);
        }
    }
}
