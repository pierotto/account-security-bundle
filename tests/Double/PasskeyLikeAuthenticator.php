<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Tests\Double;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;

/**
 * Trusts the request, only the class of its token matters.
 */
final class PasskeyLikeAuthenticator extends AbstractAuthenticator
{
    public function supports(Request $request): bool
    {
        return '/passkey' === $request->getPathInfo();
    }

    public function authenticate(Request $request): Passport
    {
        $identifier = $request->query->getString('user');
        \assert('' !== $identifier);

        return new SelfValidatingPassport(new UserBadge($identifier));
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        return null;
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response
    {
        return null;
    }
}
