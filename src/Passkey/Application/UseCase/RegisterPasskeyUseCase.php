<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Passkey\Application\UseCase;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Pierotto\AccountSecurity\Passkey\Application\Dto\NewPasskey;
use Pierotto\AccountSecurity\Passkey\Application\Factory\PasskeyFactory;
use Pierotto\AccountSecurity\Passkey\Application\Resolver\PasskeyAccountResolver;
use Pierotto\AccountSecurity\Passkey\Application\Transaction\PasskeyTransaction;
use Pierotto\AccountSecurity\Passkey\Domain\Enum\PasskeyChangeType;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\PasskeyAlreadyRegisteredException;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\PasskeyAnswerRefusedException;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\TicketStorageException;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\UnknownAccountGroupException;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\UnreadablePasskeyDataException;
use Pierotto\AccountSecurity\Passkey\Domain\Model\PasskeyAccountInterface;
use Pierotto\AccountSecurity\Passkey\Domain\Model\PasskeyInterface;
use Pierotto\AccountSecurity\Passkey\Domain\ValueObject\PasskeyChange;

final readonly class RegisterPasskeyUseCase
{
    public function __construct(
        private PasskeyFactory $passkeyFactory,
        private PasskeyTransaction $passkeyTransaction,
        private PasskeyAccountResolver $passkeyAccountResolver,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @throws PasskeyAnswerRefusedException
     * @throws PasskeyAlreadyRegisteredException
     * @throws UnreadablePasskeyDataException
     * @throws UnknownAccountGroupException
     * @throws TicketStorageException
     */
    public function execute(PasskeyAccountInterface $account, NewPasskey $input): PasskeyInterface
    {
        $accountId = $account->getAccountId();
        $provider = $this->passkeyAccountResolver->providerOf($accountId->group);
        $passkey = $this->passkeyFactory->create($accountId, $input);

        $this->passkeyTransaction->run($account, function () use ($account, $provider, $passkey): void {
            $this->entityManager->persist($passkey);

            try {
                $this->entityManager->flush();
            } catch (UniqueConstraintViolationException $e) {
                throw new PasskeyAlreadyRegisteredException($e);
            }

            $provider->onPasskeyChange($account, new PasskeyChange(PasskeyChangeType::Added, $passkey));
        });

        return $passkey;
    }
}
