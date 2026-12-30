<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Tests\Passkey\Application;

use Doctrine\DBAL\Connection;
use Pierotto\AccountSecurity\Passkey\Application\Dto\NewPasskey;
use Pierotto\AccountSecurity\Passkey\Application\Dto\PasskeyOptions;
use Pierotto\AccountSecurity\Passkey\Application\UseCase\CompletePasskeySetupUseCase;
use Pierotto\AccountSecurity\Passkey\Application\UseCase\IssuePasskeySetupLinkUseCase;
use Pierotto\AccountSecurity\Passkey\Application\UseCase\ResetPasskeysUseCase;
use Pierotto\AccountSecurity\Passkey\Application\UseCase\RevokePasskeySetupLinksUseCase;
use Pierotto\AccountSecurity\Passkey\Application\UseCase\StartPasskeyRegistrationUseCase;
use Pierotto\AccountSecurity\Passkey\Application\UseCase\StartPasskeySetupUseCase;
use Pierotto\AccountSecurity\Passkey\Domain\Enum\PasskeyChangeType;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\PasskeyAnswerRefusedException;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\PasskeySetupLinkGoneException;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\TicketStorageException;
use Pierotto\AccountSecurity\Passkey\Domain\Model\PasskeyAccountInterface;
use Pierotto\AccountSecurity\Tests\Double\Administrator;
use Pierotto\AccountSecurity\Tests\PasskeyTestCase;

final class SetupLinkTest extends PasskeyTestCase
{
    public function testANewPasskeyReplacesTheEarlierOnesAndSpendsEveryLink(): void
    {
        foreach ([$this->createMember(), new Administrator('1')] as $account) {
            $this->register($account, name: 'Lost');
            $this->register($account, name: 'Broken');
            $older = $this->issue($account);
            $link = $this->issue($account);
            $group = $account->getAccountId()->group;

            $options = $this->start($link, $group);
            self::assertUserNames($account->getPasskeyUserName(), $account->getPasskeyDisplayName(), $options->options);
            $done = $this->complete($link, $options, $group);

            self::assertTrue($done->getAccountId()->equals($account->getAccountId()));
            self::assertSame(['New'], $this->findNames($account));
            $this->assertGone($link, $group);
            $this->assertGone($older, $group);
        }

        self::assertSame(3, $this->findMember()->sessionVersion);
        self::assertSame(PasskeyChangeType::SetUp, \array_last($this->getProvider()->changes)?->type);
    }

    public function testPasskeysOfOthersStay(): void
    {
        $this->register(new Administrator('2'), name: 'Other');
        $link = $this->issue(new Administrator('1'));

        $this->complete($link, $this->start($link, 'administrator'), 'administrator');

        self::assertSame(['Other'], $this->findNames(new Administrator('2')));
    }

    public function testARefusedAnswerLeavesTheLinkAndThePasskeys(): void
    {
        $member = $this->createMember();
        $this->register($member, name: 'Old');
        $link = $this->issue($member);

        $ticket = $this->start($link)->ticket;
        self::catch(PasskeyAnswerRefusedException::class, fn () => $this->get(CompletePasskeySetupUseCase::class)->execute($link, 'member', new NewPasskey($ticket, '{}', 'New')));
        self::assertSame(['Old'], $this->findNames($member));

        $this->complete($link, $this->start($link));
        self::assertSame(['New'], $this->findNames($member));
    }

    public function testARegistrationOfAnotherAccountDoesNotFinishTheSetup(): void
    {
        $link = $this->issue($this->createMember());
        $foreign = $this->get(StartPasskeyRegistrationUseCase::class)->execute($this->createMember(2));

        self::catch(PasskeyAnswerRefusedException::class, fn () => $this->complete($link, $foreign));
    }

    public function testAFailureOfTheApplicationLeavesTheLink(): void
    {
        $member = $this->createMember();
        $this->register($member, name: 'Old');
        $link = $this->issue($member);
        $options = $this->start($link);
        $this->getProvider()->failure = new \LogicException('Sessions cannot be ended.');

        self::catch(\LogicException::class, fn () => $this->complete($link, $options));

        self::assertSame(['Old'], $this->findNames($member));
        self::assertNotSame('', $this->start($link)->ticket);
    }

    public function testNothingChangesWhenTheLinkCannotBeSpent(): void
    {
        $member = $this->createMember();
        $this->register($member, name: 'Old');
        $link = $this->issue($member);
        $ticket = $this->start($link);
        $credential = $this->createDevice()->register($ticket->options);
        $this->getProvider()->beforeReturn = function (): void {
            $this->getCache()->deletes = false;
        };

        self::catch(TicketStorageException::class, fn () => $this->get(CompletePasskeySetupUseCase::class)->execute($link, 'member', new NewPasskey($ticket->ticket, $credential, 'New')));

        self::assertSame(['Old'], $this->findNames($member));
    }

    public function testALinkIsGoneWhenItsGenerationIsMissing(): void
    {
        $member = $this->createMember();
        $link = $this->issue($member);
        self::assertNotSame('', $this->start($link)->ticket);

        $this->getCache()->deleteItem('generation.' . \hash('sha256', 'member 1'));

        $this->assertGone($link);
        // A generation of a later link must not bring the earlier one back.
        self::assertNotSame('', $this->start($this->issue($member))->ticket);
        $this->assertGone($link);
    }

    public function testTheGenerationOutlivesEveryLink(): void
    {
        $member = $this->createMember();
        $first = $this->issue($member);
        $cache = $this->getCache();
        $generationKey = 'generation.' . \hash('sha256', 'member 1');
        $isGenerationLast = static fn (string $link): bool => $cache->expiries[$generationKey] > $cache->expiries['ticket.' . \hash('sha256', $link)];

        self::assertTrue($isGenerationLast($first));
        self::assertEqualsWithDelta(\microtime(true) + 86400, $cache->expiries['ticket.' . \hash('sha256', $first)], 60);

        $second = $this->issue($member);
        self::assertTrue($isGenerationLast($second));
        self::assertNotSame('', $this->start($first)->ticket);
    }

    public function testAnAccountBlockedWhileItWaitedForTheLockKeepsItsPasskeys(): void
    {
        $member = $this->createMember();
        $this->register($member, name: 'Old');
        $link = $this->issue($member);
        $options = $this->start($link);
        // The entity manager still holds the account as it was.
        $this->get(Connection::class)->executeStatement('UPDATE member SET blocked = 1');

        $gone = self::catch(PasskeySetupLinkGoneException::class, fn () => $this->complete($link, $options));

        self::assertSame('Blocked.', $gone->accountRefusal?->getMessage());
        self::assertNull($gone->getPrevious());
        self::assertSame(['Old'], $this->findNames($member));
    }

    public function testALinkOfAnAccountDeletedWhileItWaitedForTheLockIsGone(): void
    {
        $link = $this->issue($this->createMember());
        $options = $this->start($link);
        $this->get(Connection::class)->executeStatement('DELETE FROM member');

        self::catch(PasskeySetupLinkGoneException::class, fn () => $this->complete($link, $options));

        self::assertFalse($this->get(Connection::class)->fetchOne('SELECT id FROM account_passkeys'));
    }

    public function testUnusableLinksAreAllGone(): void
    {
        $member = $this->createMember();
        $link = $this->issue($member);

        $this->assertGone('unknown');
        $this->assertGone($link, 'administrator');
        $this->assertGone($this->get(StartPasskeyRegistrationUseCase::class)->execute($member)->ticket);

        $this->get(Connection::class)->executeStatement('UPDATE member SET blocked = 1');
        $this->findMember();
        $this->assertGone($link);
        $this->get(Connection::class)->executeStatement('UPDATE member SET blocked = 0');
        $member = $this->findMember();
        self::assertNotSame('', $this->start($link)->ticket);

        $this->get(RevokePasskeySetupLinksUseCase::class)->execute($member->getAccountId());
        $this->assertGone($link);
    }

    public function testAResetLeavesOnlyTheNewLink(): void
    {
        $member = $this->createMember();
        $this->register($member);
        $older = $this->issue($member);

        $issued = $this->get(ResetPasskeysUseCase::class)->execute($member);

        self::assertSame([], $this->findNames($member));
        self::assertSame(86400, $issued->validSeconds);
        self::assertSame(PasskeyChangeType::Reset, \array_last($this->getProvider()->changes)?->type);
        $this->assertGone($older);
        $this->complete($issued->link, $this->start($issued->link));
        self::assertSame(['New'], $this->findNames($member));
    }

    private function issue(PasskeyAccountInterface $account): string
    {
        return $this->get(IssuePasskeySetupLinkUseCase::class)->execute($account)->link;
    }

    private function start(string $link, string $group = 'member'): PasskeyOptions
    {
        return $this->get(StartPasskeySetupUseCase::class)->execute($link, $group);
    }

    private function complete(string $link, PasskeyOptions $options, string $group = 'member'): PasskeyAccountInterface
    {
        return $this->get(CompletePasskeySetupUseCase::class)->execute(
            $link,
            $group,
            new NewPasskey($options->ticket, $this->createDevice()->register($options->options), 'New'),
        );
    }

    private function assertGone(string $link, string $group = 'member'): void
    {
        self::catch(PasskeySetupLinkGoneException::class, fn () => $this->start($link, $group));
        self::catch(PasskeySetupLinkGoneException::class, fn () => $this->get(CompletePasskeySetupUseCase::class)->execute($link, $group, new NewPasskey('', '', '')));
    }
}
