<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Tests\Double;

use Pierotto\AccountSecurity\TwoFactor\Application\TwoFactorCodeVerifier;
use Pierotto\AccountSecurity\TwoFactor\Domain\Exception\InvalidTwoFactorCodeException;
use Pierotto\AccountSecurity\TwoFactor\Domain\Exception\TooManyTwoFactorAttemptsException;
use Pierotto\AccountSecurity\TwoFactor\Domain\Exception\TwoFactorCodeAlreadyUsedException;
use Pierotto\AccountSecurity\TwoFactor\Domain\Model\TwoFactorAccountInterface;
use Pierotto\SymfonyCore\Domain\RateLimit\RetryAfter;
use Scheb\TwoFactorBundle\Security\TwoFactor\AuthenticationContextInterface;
use Scheb\TwoFactorBundle\Security\TwoFactor\Provider\TwoFactorFormRendererInterface;
use Scheb\TwoFactorBundle\Security\TwoFactor\Provider\TwoFactorProviderInterface;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\Security\Core\Exception\TooManyLoginAttemptsAuthenticationException;

#[AutoconfigureTag('scheb_two_factor.provider', ['alias' => 'account_security'])]
final readonly class CodeTwoFactorProvider implements TwoFactorProviderInterface
{
    public function __construct(private TwoFactorCodeVerifier $twoFactorCodeVerifier)
    {
    }

    public function beginAuthentication(AuthenticationContextInterface $context): bool
    {
        $user = $context->getUser();

        return $user instanceof TwoFactorAccountInterface && null !== $user->getTwoFactorState();
    }

    public function needsPreparation(): bool
    {
        return false;
    }

    public function prepareAuthentication(object $user): void
    {
    }

    public function validateAuthenticationCode(object $user, #[\SensitiveParameter] string $authenticationCode): bool
    {
        if (!$user instanceof TwoFactorAccountInterface) {
            return false;
        }

        try {
            $this->twoFactorCodeVerifier->verify($user, $authenticationCode);
        } catch (InvalidTwoFactorCodeException|TwoFactorCodeAlreadyUsedException) {
            return false;
        } catch (TooManyTwoFactorAttemptsException $e) {
            throw new TooManyLoginAttemptsAuthenticationException((int) \ceil(RetryAfter::seconds($e->retryAfter) / 60));
        }

        return true;
    }

    public function getFormRenderer(): TwoFactorFormRendererInterface
    {
        throw new \LogicException('The frontend shows the form.');
    }
}
