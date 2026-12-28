<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Passkey\Infrastructure\Command;

use Pierotto\AccountSecurity\Passkey\Application\Resolver\PasskeyAccountResolver;
use Pierotto\AccountSecurity\Passkey\Application\UseCase\ResetPasskeysUseCase;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\PasskeyAccountRefusedException;
use Pierotto\AccountSecurity\Passkey\Domain\Exception\UnknownAccountGroupException;
use Pierotto\AccountSecurity\Shared\Domain\Exception\InvalidAccountIdException;
use Pierotto\AccountSecurity\Shared\Domain\ValueObject\AccountId;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * For the first passkey of an account and for a lost one, when nobody can sign in.
 */
#[AsCommand(
    name: 'account-security:passkey:reset',
    description: 'Removes the passkeys of an account and prints a one-time link that sets up a new one',
)]
final class ResetPasskeysCommand extends Command
{
    public const string LINK_PLACEHOLDER = '{link}';

    public function __construct(
        private readonly PasskeyAccountResolver $passkeyAccountResolver,
        private readonly ResetPasskeysUseCase $resetPasskeysUseCase,
        private readonly string $setupUrl,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('group', InputArgument::REQUIRED, 'Group of the account')
            ->addArgument('id', InputArgument::REQUIRED, 'Id of the account in the group');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        // An environment variable has no value until now, so the configuration cannot check it.
        if (!\str_contains($this->setupUrl, self::LINK_PLACEHOLDER)) {
            $io->error(\sprintf('The option "account_security.passkey.setup_url" does not contain "%s".', self::LINK_PLACEHOLDER));

            return self::FAILURE;
        }

        /** @var string $group */
        $group = $input->getArgument('group');
        /** @var string $id */
        $id = $input->getArgument('id');

        try {
            $account = $this->passkeyAccountResolver->find(new AccountId($group, $id));
        } catch (InvalidAccountIdException|PasskeyAccountRefusedException|UnknownAccountGroupException $e) {
            $io->error($e->getMessage());

            return self::FAILURE;
        }

        if (null === $account) {
            $io->error('The account does not exist.');

            return self::FAILURE;
        }

        $link = $this->resetPasskeysUseCase->execute($account);

        $io->success(\sprintf('The passkeys are removed. The link works once, for %d minutes:', \intdiv($link->validSeconds, 60)));
        $output->writeln(\str_replace(self::LINK_PLACEHOLDER, $link->link, $this->setupUrl), OutputInterface::OUTPUT_RAW);

        return self::SUCCESS;
    }
}
