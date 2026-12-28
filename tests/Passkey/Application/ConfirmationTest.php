<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Tests\Passkey\Application;

use Pierotto\AccountSecurity\Passkey\Application\Confirmation\Confirmations;
use Pierotto\AccountSecurity\Passkey\Application\Dto\PasskeyAnswer;
use Pierotto\AccountSecurity\Passkey\Application\UseCase\ConfirmWithPasskeyUseCase;
use Pierotto\AccountSecurity\Passkey\Application\UseCase\RemovePasskeyUseCase;
use Pierotto\AccountSecurity\Passkey\Application\UseCase\StartPasskeyConfirmationUseCase;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\NoPasskeyToConfirmWithException;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\PasskeyAnswerRefusedException;
use Pierotto\AccountSecurity\Tests\Double\Administrator;
use Pierotto\AccountSecurity\Tests\Double\Json;
use Pierotto\AccountSecurity\Tests\PasskeyTestCase;

final class ConfirmationTest extends PasskeyTestCase
{
    public function testAConfirmationServesOnlyItsAccountAndEndsWithItsPasskey(): void
    {
        $member = $this->createMember();
        $device = $this->createDevice();
        $id = (string) $this->register($member, $device)->getId();
        $this->register($member);
        $confirmations = $this->get(Confirmations::class);

        $confirmation = $this->confirm($member, $device);

        $found = $confirmations->find($confirmation, $member->getAccountId());
        self::assertSame($id, $found?->passkeyId);
        self::assertEquals($found, $confirmations->find($confirmation, $member->getAccountId()));
        self::assertNull($confirmations->find($confirmation, $this->createMember(2)->getAccountId()));
        self::assertNull($confirmations->find($confirmation, new Administrator('1')->getAccountId()));

        $this->get(RemovePasskeyUseCase::class)->execute($member, $id);
        self::assertNull($confirmations->find($confirmation, $member->getAccountId()));
    }

    public function testTheApplicationGetsItsProofBack(): void
    {
        $accountId = $this->createMember()->getAccountId();
        $confirmations = $this->get(Confirmations::class);

        $confirmation = $confirmations->find($confirmations->issue($accountId, 'password:1'), $accountId);

        self::assertSame('password:1', $confirmation?->proof);
        self::assertNull($confirmation->passkeyId);
    }

    public function testAChallengeIsNotAConfirmation(): void
    {
        $member = $this->createMember();
        $this->register($member);
        $options = $this->get(StartPasskeyConfirmationUseCase::class)->execute($member);

        self::assertNull($this->get(Confirmations::class)->find($options->ticket, $member->getAccountId()));
        self::assertNull($this->get(Confirmations::class)->find('', $member->getAccountId()));
    }

    public function testAChallengeWorksOnceAndOnlyForItsAccount(): void
    {
        $member = $this->createMember();
        $device = $this->createDevice();
        $this->register($member, $device);
        $other = $this->createMember(2);
        $this->register($other, $this->createDevice());
        $confirm = $this->get(ConfirmWithPasskeyUseCase::class);

        $options = $this->get(StartPasskeyConfirmationUseCase::class)->execute($member);
        $answer = new PasskeyAnswer($options->ticket, $device->sign($options->options));
        self::catch(PasskeyAnswerRefusedException::class, static fn () => $confirm->execute($other, $answer));
        self::catch(PasskeyAnswerRefusedException::class, static fn () => $confirm->execute($member, $answer));
    }

    public function testAPasskeyOfAnotherAccountDoesNotConfirm(): void
    {
        $member = $this->createMember();
        $this->register($member);
        $foreignDevice = $this->createDevice();
        $this->register($this->createMember(2), $foreignDevice);

        $options = $this->get(StartPasskeyConfirmationUseCase::class)->execute($member);
        $answer = $foreignDevice->sign(Json::with($options->options, ['allowCredentials' => []]));

        $refusal = self::catch(PasskeyAnswerRefusedException::class, fn () => $this->get(ConfirmWithPasskeyUseCase::class)->execute($member, new PasskeyAnswer($options->ticket, $answer)));
        self::assertSame('The response names no passkey of the account.', $refusal->getMessage());
    }

    public function testAnAccountWithoutAPasskeyHasNothingToConfirmWith(): void
    {
        $this->expectException(NoPasskeyToConfirmWithException::class);

        $this->get(StartPasskeyConfirmationUseCase::class)->execute($this->createMember());
    }
}
