<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Tests\Passkey\Application;

use PHPUnit\Framework\TestCase;
use Pierotto\AccountSecurity\Passkey\Application\Resolver\PasskeyAccountResolver;
use Pierotto\AccountSecurity\Passkey\Application\Resolver\PasskeyNamesResolver;
use Pierotto\AccountSecurity\Tests\Double\Administrator;
use Pierotto\AccountSecurity\Tests\Double\AdministratorProvider;
use Pierotto\AccountSecurity\Tests\Double\NamesTranslator;
use Pierotto\AccountSecurity\Tests\Double\TranslatedNamesProvider;

final class PasskeyNamesResolverTest extends TestCase
{
    public function testOfTwoProvidersOfAGroupTheOneThatServesTheAccountNamesIt(): void
    {
        $plain = new AdministratorProvider();
        $naming = new TranslatedNamesProvider($plain, new NamesTranslator());

        foreach ([[$plain, $naming, '1'], [$naming, $plain, '1 (Example: administration)']] as [$first, $second, $userName]) {
            $passkeyAccountResolver = new PasskeyAccountResolver([$first, $second]);

            self::assertSame($first, $passkeyAccountResolver->providerOf(AdministratorProvider::GROUP));
            self::assertSame($userName, new PasskeyNamesResolver($passkeyAccountResolver)->namesOf(new Administrator('1'))->userName);
        }
    }
}
