<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Tests\Passkey\Application;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Pierotto\AccountSecurity\Passkey\Application\Dto\NewPasskey;
use Pierotto\AccountSecurity\Passkey\Application\UseCase\IssuePasskeySetupLinkUseCase;
use Pierotto\AccountSecurity\Passkey\Application\UseCase\RegisterPasskeyUseCase;
use Pierotto\AccountSecurity\Passkey\Application\UseCase\RemoveAllPasskeysUseCase;
use Pierotto\AccountSecurity\Passkey\Application\UseCase\RemovePasskeyUseCase;
use Pierotto\AccountSecurity\Passkey\Application\UseCase\RenamePasskeyUseCase;
use Pierotto\AccountSecurity\Passkey\Application\UseCase\StartPasskeyRegistrationUseCase;
use Pierotto\AccountSecurity\Passkey\Application\UseCase\StartPasskeySetupUseCase;
use Pierotto\AccountSecurity\Passkey\Domain\Enum\PasskeyChangeType;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\LastPasskeyException;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\PasskeyAlreadyRegisteredException;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\PasskeyAnswerRefusedException;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\PasskeyNotFoundException;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\PasskeySetupLinkGoneException;
use Pierotto\AccountSecurity\Shared\Domain\Exception\DetachedAccountException;
use Pierotto\AccountSecurity\Tests\Double\Administrator;
use Pierotto\AccountSecurity\Tests\Double\Json;
use Pierotto\AccountSecurity\Tests\PasskeyTestCase;
use Pierotto\SymfonyCore\Domain\Transaction\TransactionInterface;

final class ManagePasskeysTest extends PasskeyTestCase
{
    public function testRegistersAPasskeyTogetherWithTheChangeOfTheAccount(): void
    {
        self::mockTime('2027-03-01 08:00:00');
        $member = $this->createMember();

        $passkey = $this->register($member, name: 'Žlutý telefon');

        self::assertSame(['Žlutý telefon'], $this->findNames($member));
        self::assertSame('2027-03-01 08:00:00', $passkey->getCreatedAt()?->format('Y-m-d H:i:s'));
        self::assertSame(1, $this->findMember()->sessionVersion);
        self::assertSame([PasskeyChangeType::Added], $this->getChangeTypes());
    }

    public function testNothingIsSavedWhenTheApplicationFails(): void
    {
        $member = $this->createMember();
        $this->getProvider()->failure = new \LogicException('Sessions cannot be ended.');

        self::catch(\LogicException::class, fn () => $this->register($member));

        self::assertSame([], $this->findNames($member));
        self::assertSame(0, $this->findMember()->sessionVersion);
    }

    public function testADetachedAccountIsRefusedBeforeAnythingChanges(): void
    {
        $member = $this->createMember(hasPassword: true);
        $id = (string) $this->register($member)->getId();
        $this->get(EntityManagerInterface::class)->clear();

        self::catch(DetachedAccountException::class, fn () => $this->get(RemovePasskeyUseCase::class)->execute($member, $id));

        self::assertSame(['Phone'], $this->findNames($member));
    }

    public function testAUniqueIndexOfTheApplicationIsNotAPasskeyRegisteredBefore(): void
    {
        $member = $this->createMember();
        $this->createMember(2);
        $this->getProvider()->beforeReturn = function (): void {
            $this->get(Connection::class)->executeStatement('INSERT INTO member (id, has_password, session_version, blocked) VALUES (2, 0, 0, 0)');
        };

        self::catch(UniqueConstraintViolationException::class, fn () => $this->register($member));

        self::assertSame([], $this->findNames($member));
    }

    public function testRegistrationOptionsExcludeThePasskeysOfTheAccount(): void
    {
        $member = $this->createMember();
        $passkey = $this->register($member);
        $this->register(new Administrator('1'));

        $options = $this->get(StartPasskeyRegistrationUseCase::class)->execute($member);

        self::assertSame([$passkey->getCredentialId()], Json::column($options->options, 'excludeCredentials', 'id'));
        self::assertUserNames('member1@example.com', 'Member 1', $options->options);
    }

    public function testATicketRegistersOnceAndOnlyForItsAccount(): void
    {
        $member = $this->createMember();
        $device = $this->createDevice();
        $register = $this->get(RegisterPasskeyUseCase::class);

        $options = $this->get(StartPasskeyRegistrationUseCase::class)->execute($member);
        $input = new NewPasskey($options->ticket, $device->register($options->options), 'Phone');
        foreach ([$this->createMember(2), new Administrator('1')] as $other) {
            $options = $this->get(StartPasskeyRegistrationUseCase::class)->execute($member);
            $foreign = new NewPasskey($options->ticket, $device->register($options->options), 'Phone');
            self::catch(PasskeyAnswerRefusedException::class, static fn () => $register->execute($other, $foreign));
        }
        $register->execute($member, $input);
        self::catch(PasskeyAnswerRefusedException::class, static fn () => $register->execute($member, $input));

        self::assertSame(['Phone'], $this->findNames($member));
    }

    public function testACredentialIsRegisteredOnlyOnce(): void
    {
        $member = $this->createMember();
        $start = $this->get(StartPasskeyRegistrationUseCase::class);
        $register = $this->get(RegisterPasskeyUseCase::class);
        $options = $start->execute($member);
        $credential = $this->createDevice()->register($options->options);
        $register->execute($member, new NewPasskey($options->ticket, $credential, 'Phone'));

        // The same challenge again, which only a broken cache or a copied one would allow.
        $item = $this->getCache()->getItem('ticket.' . \hash('sha256', 'again'));
        $item->set(['purpose' => 'registration', 'group' => 'member', 'accountId' => '1', 'area' => '', 'options' => $options->options]);
        $this->getCache()->save($item);

        self::catch(PasskeyAlreadyRegisteredException::class, static fn () => $register->execute($member, new NewPasskey('again', $credential, 'Copy')));
        self::assertSame(['Phone'], $this->findNames($member));
    }

    public function testRenamesOnlyAnOwnPasskey(): void
    {
        $member = $this->createMember();
        $id = (string) $this->register($member)->getId();
        $rename = $this->get(RenamePasskeyUseCase::class);

        $rename->execute($member, $id, 'Tablet');
        self::catch(PasskeyNotFoundException::class, fn () => $rename->execute($this->createMember(2), $id, 'Stolen'));

        self::assertSame(['Tablet'], $this->findNames($member));
    }

    public function testAPasskeyRemovedMeanwhileIsNotRenamed(): void
    {
        $member = $this->createMember();
        $id = (string) $this->register($member)->getId();
        $this->get(Connection::class)->executeStatement('DELETE FROM account_passkeys');

        self::catch(PasskeyNotFoundException::class, fn () => $this->get(RenamePasskeyUseCase::class)->execute($member, $id, 'Tablet'));
    }

    public function testRemovesAPasskeyTogetherWithTheChangeOfTheAccount(): void
    {
        $member = $this->createMember();
        $first = $this->register($member, name: 'First');
        $this->register($member, name: 'Second');

        $this->get(RemovePasskeyUseCase::class)->execute($member, (string) $first->getId());

        self::assertSame(['Second'], $this->findNames($member));
        self::assertSame(3, $this->findMember()->sessionVersion);
        self::assertSame([PasskeyChangeType::Added, PasskeyChangeType::Added, PasskeyChangeType::Removed], $this->getChangeTypes());
    }

    public function testTheLastPasskeyStaysUnlessTheAccountHasAnotherWayIn(): void
    {
        $remove = $this->get(RemovePasskeyUseCase::class);
        foreach ([$this->createMember(), new Administrator('1')] as $account) {
            $id = (string) $this->register($account)->getId();
            self::catch(LastPasskeyException::class, static fn () => $remove->execute($account, $id));
            self::assertSame(['Phone'], $this->findNames($account));
        }

        $member = $this->createMember(2, hasPassword: true);
        $remove->execute($member, (string) $this->register($member)->getId());
        self::assertSame([], $this->findNames($member));
    }

    public function testTheLastPasskeyIsJudgedByTheSavedStateOfTheAccount(): void
    {
        $member = $this->createMember(hasPassword: true);
        $id = (string) $this->register($member)->getId();
        $this->get(Connection::class)->executeStatement('UPDATE member SET has_password = 0');

        self::catch(LastPasskeyException::class, fn () => $this->get(RemovePasskeyUseCase::class)->execute($member, $id));
    }

    public function testAForeignPasskeyCannotBeRemoved(): void
    {
        $member = $this->createMember();
        $id = (string) $this->register($member)->getId();
        $other = $this->createMember(2, hasPassword: true);

        foreach ([$id, 'malformed'] as $unknown) {
            self::catch(PasskeyNotFoundException::class, fn () => $this->get(RemovePasskeyUseCase::class)->execute($other, $unknown));
        }

        self::assertSame(['Phone'], $this->findNames($member));
    }

    public function testRemovesAllPasskeysOfOneAccountAndItsLinksInTheTransactionOfTheApplication(): void
    {
        $member = $this->createMember();
        $this->register($member);
        $this->register($member);
        $other = $this->createMember(2);
        $this->register($other);
        $link = $this->get(IssuePasskeySetupLinkUseCase::class)->execute($member)->link;

        $entityManager = $this->get(EntityManagerInterface::class);
        $removed = $this->get(TransactionInterface::class)->run(function () use ($member, $entityManager): int {
            $removed = $this->get(RemoveAllPasskeysUseCase::class)->execute($member);
            $entityManager->remove($member);

            return $removed;
        });

        self::assertSame(2, $removed);
        self::assertSame(['Phone'], $this->findNames($other));
        self::assertSame(1, $this->countPasskeys());
        self::catch(PasskeySetupLinkGoneException::class, fn () => $this->get(StartPasskeySetupUseCase::class)->execute($link, 'member'));
    }

    private function countPasskeys(): int
    {
        return (int) $this->get(Connection::class)->executeQuery('SELECT id FROM account_passkeys')->rowCount();
    }

    /**
     * @return list<PasskeyChangeType>
     */
    private function getChangeTypes(): array
    {
        return \array_column($this->getProvider()->changes, 'type');
    }
}
