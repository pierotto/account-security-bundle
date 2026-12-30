<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Tests\Double;

use Pierotto\AccountSecurity\Passkey\Domain\Model\PasskeyAccountInterface;
use Pierotto\AccountSecurity\Passkey\Domain\Provider\PasskeyAccountProviderInterface;
use Pierotto\AccountSecurity\Passkey\Domain\Provider\PasskeyNamesProviderInterface;
use Pierotto\AccountSecurity\Passkey\Domain\ValueObject\PasskeyChange;
use Pierotto\AccountSecurity\Passkey\Domain\ValueObject\PasskeyNames;
use Pierotto\AccountSecurity\Tests\Entity\Member;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Names the accounts of any group, in Czech those from the database.
 */
final readonly class TranslatedNamesProvider implements PasskeyNamesProviderInterface
{
    public function __construct(
        private PasskeyAccountProviderInterface $passkeyAccountProvider,
        private TranslatorInterface $translator,
    ) {
    }

    public function group(): string
    {
        return $this->passkeyAccountProvider->group();
    }

    public function find(string $id): ?PasskeyAccountInterface
    {
        return $this->passkeyAccountProvider->find($id);
    }

    public function onPasskeyChange(PasskeyAccountInterface $account, PasskeyChange $change): void
    {
        $this->passkeyAccountProvider->onPasskeyChange($account, $change);
    }

    public function namesOf(PasskeyAccountInterface $account): PasskeyNames
    {
        $locale = $this->localeOf($account);

        return new PasskeyNames(
            $this->translator->trans('passkey.user_name', ['name' => $account->getPasskeyUserName()], locale: $locale),
            $this->translator->trans('passkey.display_name', ['name' => $account->getPasskeyDisplayName()], locale: $locale),
        );
    }

    private function localeOf(PasskeyAccountInterface $account): string
    {
        return $account instanceof Member ? 'cs' : 'en';
    }
}
