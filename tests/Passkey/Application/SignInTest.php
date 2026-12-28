<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Tests\Passkey\Application;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Pierotto\AccountSecurity\Passkey\Application\Dto\PasskeyAnswer;
use Pierotto\AccountSecurity\Passkey\Application\Dto\PasskeyOptions;
use Pierotto\AccountSecurity\Passkey\Application\Dto\PasskeySignIn;
use Pierotto\AccountSecurity\Passkey\Application\Transaction\PasskeyUseTransaction;
use Pierotto\AccountSecurity\Passkey\Application\UseCase\RemovePasskeyUseCase;
use Pierotto\AccountSecurity\Passkey\Application\UseCase\SignInWithPasskeyUseCase;
use Pierotto\AccountSecurity\Passkey\Application\UseCase\StartPasskeyRegistrationUseCase;
use Pierotto\AccountSecurity\Passkey\Application\UseCase\StartPasskeySignInUseCase;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\InvalidPasskeyResponseException;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\PasskeyNotFoundException;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\PasskeySignInRefusedException;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\UnreadablePasskeyDataException;
use Pierotto\AccountSecurity\Tests\Double\Administrator;
use Pierotto\AccountSecurity\Tests\Double\Json;
use Pierotto\AccountSecurity\Tests\PasskeyTestCase;

final class SignInTest extends PasskeyTestCase
{
    public function testSignsInAndRecordsTheUse(): void
    {
        $device = $this->createDevice();
        $passkey = $this->register($this->createMember(), $device);
        self::mockTime('2027-03-01 08:00:00');

        $options = $this->start();
        $signIn = $this->signIn($options, $device->sign($options->options));

        self::assertSame('1', $signIn->account->getAccountId()->id);
        self::assertSame((string) $passkey->getId(), $signIn->passkeyId);
        $row = $this->get(Connection::class)->fetchAssociative('SELECT last_used_at, credential FROM account_passkeys');
        self::assertIsArray($row);
        self::assertSame('2027-03-01 08:00:00', $row['last_used_at']);
        self::assertIsString($row['credential']);
        self::assertSame(1, Json::get($row['credential'], 'counter'));
    }

    public function testAnAccountOutsideTheDatabaseSignsIn(): void
    {
        $device = $this->createDevice();
        $this->register(new Administrator('1'), $device);

        $options = $this->start('administrator');
        $signIn = $this->signIn($options, $device->sign($options->options), 'administrator');

        self::assertSame('1', $signIn->account->getAccountId()->id);
    }

    public function testOptionsNameNoPasskey(): void
    {
        $this->register($this->createMember());

        self::assertSame([], Json::get($this->start()->options, 'allowCredentials'));
    }

    public function testATicketWorksOnceEvenAfterAFailure(): void
    {
        $device = $this->createDevice();
        $this->register($this->createMember(), $device);

        $options = $this->start();
        $answer = $device->sign($options->options);
        $this->signIn($options, $answer);
        $this->assertRefused('The ticket is unknown', fn () => $this->signIn($options, $answer));

        $options = $this->start();
        $this->assertRefused('The response names no passkey.', fn () => $this->signIn($options, 'garbage'));
        $this->assertRefused('The ticket is unknown', fn () => $this->signIn($options, $device->sign($options->options)));
    }

    public function testATicketIsNotAcceptedElsewhere(): void
    {
        $device = $this->createDevice();
        $member = $this->createMember();
        $this->register($member, $device);

        $options = $this->start();
        $this->assertRefused('The ticket is unknown', fn () => $this->signIn($options, $device->sign($options->options), 'administrator'));

        $options = $this->start(area: 'shop');
        $this->assertRefused('The ticket is unknown', fn () => $this->signIn($options, $device->sign($options->options), area: 'office'));

        $options = $this->start(area: 'shop');
        self::assertSame('1', $this->signIn($options, $device->sign($options->options), area: 'shop')->account->getAccountId()->id);

        $registration = $this->get(StartPasskeyRegistrationUseCase::class)->execute($member);
        $this->assertRefused('The ticket is unknown', fn () => $this->signIn($registration, $device->sign($this->start()->options)));
    }

    public function testAPasskeyOfAnotherGroupIsRefused(): void
    {
        $device = $this->createDevice();
        $this->register(new Administrator('1'), $device);
        $options = $this->start();

        $this->assertRefused('The passkey belongs to another group', fn () => $this->signIn($options, $device->sign($options->options)));
    }

    public function testAForgedAnswerIsRefusedAndRecordsNothing(): void
    {
        $device = $this->createDevice();
        $this->register($this->createMember(), $device);
        $options = $this->start();
        $answer = Json::with($device->sign($options->options), ['signature' => 'AAAA'], 'response');

        $refusal = $this->assertRefused('The response does not prove the passkey.', fn () => $this->signIn($options, $answer));

        self::assertNotNull($refusal->passkey);
        self::assertNull($this->get(Connection::class)->fetchOne('SELECT last_used_at FROM account_passkeys'));
    }

    public function testOnlyAnUnknownPasskeyIsToldApart(): void
    {
        $device = $this->createDevice();
        $member = $this->createMember(hasPassword: true);
        $passkey = $this->register($member, $device);
        $this->get(RemovePasskeyUseCase::class)->execute($member, (string) $passkey->getId());
        $options = $this->start();

        self::assertTrue($this->assertRefused('No passkey has', fn () => $this->signIn($options, $device->sign($options->options)))->unknownPasskey);
        self::assertFalse($this->assertRefused('The ticket is unknown', fn () => $this->signIn($options, ''))->unknownPasskey);
    }

    public function testTheAnswerIsJudgedByTheSavedStateOfThePasskey(): void
    {
        $member = $this->createMember();
        $device = $this->createDevice();
        $passkey = $this->register($member, $device);
        $transaction = $this->get(PasskeyUseTransaction::class);
        $options = $this->start()->options;
        $response = $device->sign($options);

        // Another request moved the counter since the passkey was read.
        $this->get(Connection::class)->executeStatement("UPDATE account_passkeys SET credential = JSON_SET(credential, '$.counter', 5)");
        self::catch(InvalidPasskeyResponseException::class, static fn () => $transaction->run($member, $passkey, $options, $response));

        $this->get(Connection::class)->executeStatement('DELETE FROM account_passkeys');
        self::catch(PasskeyNotFoundException::class, static fn () => $transaction->run($member, $passkey, $options, $response));
    }

    public function testAnAccountBlockedWhileItWaitedForTheLockIsRefused(): void
    {
        $device = $this->createDevice();
        $this->register($this->createMember(), $device);
        // The entity manager still holds the account as it was.
        $this->get(Connection::class)->executeStatement('UPDATE member SET blocked = 1');
        $options = $this->start();

        $this->assertRefused('The application refused', fn () => $this->signIn($options, $device->sign($options->options)));
    }

    public function testAnAccountDeletedWhileItWaitedForTheLockIsRefused(): void
    {
        $device = $this->createDevice();
        $this->register($this->createMember(), $device);
        $this->get(Connection::class)->executeStatement('DELETE FROM member');
        $options = $this->start();

        $this->assertRefused('The account of the passkey no longer exists.', fn () => $this->signIn($options, $device->sign($options->options)));
    }

    public function testTheApplicationMayRefuseTheAccount(): void
    {
        $device = $this->createDevice();
        $this->register($this->createMember(), $device);

        $this->get(Connection::class)->executeStatement('UPDATE member SET blocked = 1');
        $this->findMember();
        $options = $this->start();
        $refusal = $this->assertRefused('The application refused', fn () => $this->signIn($options, $device->sign($options->options)));
        self::assertNull($refusal->getPrevious());
        self::assertSame('Blocked.', $refusal->accountRefusal?->getMessage());

        $options = $this->start();
        $refusal = $this->assertRefused('The response does not prove', fn () => $this->signIn($options, Json::with($device->sign($options->options), ['signature' => 'AAAA'], 'response')));
        self::assertNull($refusal->accountRefusal);
    }

    public function testAPasskeyOfADeletedAccountIsRefused(): void
    {
        $device = $this->createDevice();
        $this->register($this->createMember(), $device);
        $this->get(Connection::class)->executeStatement('DELETE FROM member');
        $this->get(EntityManagerInterface::class)->clear();
        $options = $this->start();

        $this->assertRefused('The account of the passkey no longer exists.', fn () => $this->signIn($options, $device->sign($options->options)));
    }

    public function testBrokenStoredDataIsNotARefusal(): void
    {
        $device = $this->createDevice();
        $this->register($this->createMember(), $device);
        $this->get(Connection::class)->executeStatement("UPDATE account_passkeys SET credential = '{}'");
        $this->findMember();
        $options = $this->start();

        self::catch(UnreadablePasskeyDataException::class, fn () => $this->signIn($options, $device->sign($options->options)));
    }

    private function start(string $group = 'member', string $area = ''): PasskeyOptions
    {
        return $this->get(StartPasskeySignInUseCase::class)->execute($group, $area);
    }

    private function signIn(PasskeyOptions $options, string $answer, string $group = 'member', string $area = ''): PasskeySignIn
    {
        return $this->get(SignInWithPasskeyUseCase::class)->execute(new PasskeyAnswer($options->ticket, $answer), $group, $area);
    }

    /**
     * @param non-empty-string $reason
     */
    private function assertRefused(string $reason, \Closure $step): PasskeySignInRefusedException
    {
        $refusal = self::catch(PasskeySignInRefusedException::class, $step);
        self::assertStringStartsWith($reason, $refusal->getMessage());

        return $refusal;
    }
}
