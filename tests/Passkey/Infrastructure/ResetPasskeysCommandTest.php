<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Tests\Passkey\Infrastructure;

use Pierotto\AccountSecurity\Passkey\Application\Resolver\PasskeyAccountResolver;
use Pierotto\AccountSecurity\Passkey\Application\UseCase\ResetPasskeysUseCase;
use Pierotto\AccountSecurity\Passkey\Application\UseCase\StartPasskeySetupUseCase;
use Pierotto\AccountSecurity\Passkey\Infrastructure\Command\ResetPasskeysCommand;
use Pierotto\AccountSecurity\Tests\Double\Administrator;
use Pierotto\AccountSecurity\Tests\PasskeyTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

final class ResetPasskeysCommandTest extends PasskeyTestCase
{
    public function testRemovesThePasskeysAndPrintsAWorkingLink(): void
    {
        $this->register(new Administrator('1'));
        $tester = new CommandTester(new Application($this->kernel)->find('account-security:passkey:reset'));

        self::assertSame(0, $tester->execute(['group' => 'administrator', 'id' => '1']));

        self::assertSame([], $this->findNames(new Administrator('1')));
        $link = \explode('https://www.example.com/setup#', \trim($tester->getDisplay()))[1] ?? '';
        self::assertNotSame('', $this->get(StartPasskeySetupUseCase::class)->execute($link, 'administrator')->ticket);
    }

    public function testChangesNothingWhenItCannotPrintALink(): void
    {
        $this->register(new Administrator('1'));
        $command = new ResetPasskeysCommand($this->get(PasskeyAccountResolver::class), $this->get(ResetPasskeysUseCase::class), 'https://www.example.com/setup');

        self::assertSame(1, new CommandTester($command)->execute(['group' => 'administrator', 'id' => '1']));

        self::assertSame(['Phone'], $this->findNames(new Administrator('1')));
    }

    public function testRefusesAnUnknownAccount(): void
    {
        $tester = new CommandTester(new Application($this->kernel)->find('account-security:passkey:reset'));

        foreach (['The account does not exist.' => ['administrator', '9'], 'No passkey account provider' => ['nobody', '1'], 'The group or the id' => ['administrator', 'a b']] as $message => [$group, $id]) {
            self::assertSame(1, $tester->execute(['group' => $group, 'id' => $id]));
            self::assertStringContainsString($message, $tester->getDisplay());
        }
    }
}
