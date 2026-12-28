<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Passkey\Application\UseCase;

use Pierotto\AccountSecurity\Passkey\Application\Dto\PasskeyAnswer;
use Pierotto\AccountSecurity\Passkey\Application\Dto\PasskeySignIn;
use Pierotto\AccountSecurity\Passkey\Application\Resolver\PasskeyAccountResolver;
use Pierotto\AccountSecurity\Passkey\Application\Transaction\PasskeyUseTransaction;
use Pierotto\AccountSecurity\Passkey\Domain\Ceremony\PasskeyCeremonyInterface;
use Pierotto\AccountSecurity\Passkey\Domain\Enum\PasskeyTicketPurpose;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\InvalidPasskeyResponseException;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\PasskeyAccountRefusedException;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\PasskeyNotFoundException;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\PasskeySignInRefusedException;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\TicketStorageException;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\UnknownAccountGroupException;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\UnreadablePasskeyDataException;
use Pierotto\AccountSecurity\Passkey\Domain\Model\PasskeyAccountInterface;
use Pierotto\AccountSecurity\Passkey\Domain\Model\PasskeyInterface;
use Pierotto\AccountSecurity\Passkey\Domain\Repository\PasskeyRepositoryInterface;
use Pierotto\AccountSecurity\Passkey\Domain\Store\PasskeyTicketStoreInterface;
use Pierotto\SymfonyCore\Domain\Exception\EntityNotFoundException;

/**
 * The ticket is spent before the answer is checked, so a failed attempt cannot be repeated with it.
 */
final readonly class SignInWithPasskeyUseCase
{
    public function __construct(
        private PasskeyTicketStoreInterface $passkeyTicketStore,
        private PasskeyCeremonyInterface $passkeyCeremony,
        private PasskeyRepositoryInterface $passkeyRepository,
        private PasskeyAccountResolver $passkeyAccountResolver,
        private PasskeyUseTransaction $passkeyUseTransaction,
    ) {
    }

    /**
     * @throws PasskeySignInRefusedException
     * @throws UnreadablePasskeyDataException
     * @throws UnknownAccountGroupException
     * @throws TicketStorageException
     */
    public function execute(PasskeyAnswer $input, string $group, string $area = ''): PasskeySignIn
    {
        $options = $this->takeOptions($input->ticket, $group, $area);
        $passkey = $this->findPasskey($input->credential, $group);

        try {
            // The account is looked at only now, or a refusal would tell something to a client who proved nothing.
            $this->passkeyCeremony->verify($options, $input->credential, $passkey);
            $this->passkeyUseTransaction->run($this->findAccount($passkey), $passkey, $options, $input->credential);
        } catch (InvalidPasskeyResponseException $e) {
            throw PasskeySignInRefusedException::invalidResponse($passkey, $e);
        } catch (PasskeyNotFoundException) {
            throw PasskeySignInRefusedException::unknownPasskey();
        } catch (EntityNotFoundException) {
            throw PasskeySignInRefusedException::accountNotFound($passkey);
        }

        // Once more: it was read again under the lock and may be blocked since.
        return new PasskeySignIn($this->findAccount($passkey), (string) $passkey->getId());
    }

    /**
     * @throws PasskeySignInRefusedException
     * @throws TicketStorageException
     */
    private function takeOptions(#[\SensitiveParameter] string $ticket, string $group, string $area): string
    {
        $taken = $this->passkeyTicketStore->take($ticket);

        if (null === $taken || null === $taken->options || PasskeyTicketPurpose::SignIn !== $taken->purpose
            || $group !== $taken->group || $area !== $taken->area) {
            throw PasskeySignInRefusedException::ticketNotValid();
        }

        return $taken->options;
    }

    /**
     * @throws PasskeySignInRefusedException
     */
    private function findPasskey(string $credential, string $group): PasskeyInterface
    {
        try {
            $credentialId = $this->passkeyCeremony->credentialIdOf($credential);
        } catch (InvalidPasskeyResponseException $e) {
            throw PasskeySignInRefusedException::unreadableResponse($e);
        }

        $passkey = $this->passkeyRepository->findOneByCredentialId($credentialId)
            ?? throw PasskeySignInRefusedException::unknownPasskey();

        if ($group !== $passkey->getAccountId()->group) {
            throw PasskeySignInRefusedException::passkeyOfAnotherGroup($passkey);
        }

        return $passkey;
    }

    /**
     * @throws PasskeySignInRefusedException
     * @throws UnknownAccountGroupException
     */
    private function findAccount(PasskeyInterface $passkey): PasskeyAccountInterface
    {
        try {
            return $this->passkeyAccountResolver->find($passkey->getAccountId())
                ?? throw PasskeySignInRefusedException::accountNotFound($passkey);
        } catch (PasskeyAccountRefusedException $e) {
            throw PasskeySignInRefusedException::accountRefused($passkey, $e);
        }
    }
}
