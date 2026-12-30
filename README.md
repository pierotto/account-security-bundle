# Account security bundle

Passkeys and two-factor authentication for Symfony applications. The accounts, the API and the pages stay in the application. Each part is turned on separately.

[Passkeys](#passkeys):

- registering a passkey and signing in with it
- confirming a sensitive action with a passkey, or with another proof of the application
- renaming and removing passkeys, the last one is protected
- one-time links that set up the first passkey or replace a lost one, also from the command line
- several groups of accounts in one application, and accounts that are not in the database

[Two-factor authentication](#two-factor-authentication):

- codes of an authenticator app (TOTP), each accepted once
- backup codes, stored under a key that is not in the database
- one limit of attempts for every place that asks for a code

## Installation

Requires PHP 8.5, Symfony 8.1 and MariaDB. Tested with MariaDB 11.8.

```bash
composer require pierotto/account-security-bundle
```

Without Symfony Flex, add both `Pierotto\SymfonyCore\SymfonyCoreBundle` and `Pierotto\AccountSecurity\AccountSecurityBundle` to `config/bundles.php`.

One-time tickets and codes and the limit of attempts are guarded by `symfony/lock`. With more servers set `framework.lock` to a store they share, the default one works only on a single server.

## Passkeys

```yaml
# config/packages/account_security.yaml
account_security:
    passkey:
        origin: 'https://www.example.com'
        ticket_cache: passkey.ticket.cache
        # rp_id: example.com
        # setup_link_ttl: 86400
        # setup_url: 'https://www.example.com/passkey-setup#{link}'
```

| Option | Meaning |
|---|---|
| `origin` | Address of the site. Answers from any other address are refused. |
| `rp_id` | Domain the passkeys are bound to, by default the host of `origin` without `www`. **Every passkey stops working when it changes.** |
| `ticket_cache` | Cache pool for tickets and setup links. All servers have to share it and a deploy must not clear it. |
| `setup_link_ttl` | Seconds a setup link works, a day by default. |
| `setup_url` | Address of the setup page, `{link}` is replaced with the link. It adds the [command](#setup-links). Put the link after `#`, so it does not get into logs. |

Without `passkey`, or with `enabled: false`, there are no services and no table.

```yaml
# config/packages/cache.yaml
framework:
    cache:
        prefix_seed: my_app # otherwise a deploy to a new directory loses every ticket and link
        pools:
            passkey.ticket.cache:
                adapter: cache.adapter.redis
```

The table is `account_passkeys`. Create it with `doctrine:migrations:diff`.

### What the application provides

The account, which may be an entity or a plain object:

```php
use Pierotto\AccountSecurity\Passkey\Domain\Model\PasskeyAccountInterface;
use Pierotto\AccountSecurity\Shared\Domain\ValueObject\AccountId;

class User implements PasskeyAccountInterface
{
    public function getAccountId(): AccountId
    {
        return new AccountId('user', (string) $this->id);
    }

    public function getPasskeyUserName(): string
    {
        return $this->email;
    }

    public function getPasskeyDisplayName(): string
    {
        return $this->name;
    }

    public function canSignInWithoutPasskey(): bool
    {
        return null !== $this->password;
    }
}
```

And one provider for each group of accounts. It is found by its interface:

```php
use Pierotto\AccountSecurity\Passkey\Domain\Model\PasskeyAccountInterface;
use Pierotto\AccountSecurity\Passkey\Domain\Provider\PasskeyAccountProviderInterface;
use Pierotto\AccountSecurity\Passkey\Domain\ValueObject\PasskeyChange;

final readonly class UserPasskeyAccountProvider implements PasskeyAccountProviderInterface
{
    public function group(): string
    {
        return 'user';
    }

    public function find(string $id): ?PasskeyAccountInterface
    {
        // Throw a PasskeyAccountRefusedException with your reason when the account may not sign in.
        return $this->userRepository->findOneOrNull((int) $id);
    }

    public function onPasskeyChange(PasskeyAccountInterface $account, PasskeyChange $change): void
    {
        // Runs in the transaction that saves the change. Do not flush.
        $this->sessionEnder->end($account);
    }
}
```

The group has at most 32 characters and the id 64, both of visible ASCII.

#### Names a device shows

By default they are `getPasskeyUserName()` and `getPasskeyDisplayName()` of the account. When they need a service, for example a translator for `jane@example.com (Example: administration)` in the language of the account, let the provider of the group implement `PasskeyNamesProviderInterface`, which extends `PasskeyAccountProviderInterface`:

```php
use Pierotto\AccountSecurity\Passkey\Domain\Provider\PasskeyNamesProviderInterface;
use Pierotto\AccountSecurity\Passkey\Domain\ValueObject\PasskeyNames;

final readonly class UserPasskeyAccountProvider implements PasskeyNamesProviderInterface
{
    // group(), find() and onPasskeyChange() stay the same

    public function namesOf(PasskeyAccountInterface $account): PasskeyNames
    {
        $locale = $this->localeOf($account);

        return new PasskeyNames(
            $this->translator->trans('passkey.user_name', ['name' => $account->getPasskeyUserName()], locale: $locale),
            $this->translator->trans('passkey.display_name', ['name' => $account->getPasskeyDisplayName()], locale: $locale),
        );
    }
}
```

Keep giving your account to the use cases, not an object wrapped around it: an entity is locked only as itself. The names are used both when a passkey is added and when it is set up by a link. They are sent as they are, an empty one too, and a device may cut a name after 64 bytes. It keeps the names from the time the passkey was made.

#### What stays in the application

- **A limit of requests per IP address** on the public operations: the options of a sign-in, the sign-in and both steps of a setup. The bundle has none.
- **Sessions.** Issue one after a sign-in, end the others in `onPasskeyChange()`. An account without a session version can keep the `passkeyId` of the sign-in in the session and check with `PasskeyRepositoryInterface::findOneOf()` that it still exists.
- **A session ended meanwhile.** A request that adds a passkey may wait while another one resets the account and ends its sessions. Check in `onPasskeyChange()` that the session of the request is still valid, and throw when it is not: nothing is saved then.
- **E-mails and the audit log**, sent after the use case returns. A setup link is a password for its whole life, do not log it.
- **Who may do what**: that a registration needs a confirmation, and that nobody adds a passkey while impersonating another user.
- The API or the controllers, their validation and translations. A name of a passkey has at most `PasskeyInterface::NAME_MAX_LENGTH` characters.

### Use

Every step is a use case with `execute()`. Options are JSON for the browser: pass them on as they are, and send back `JSON.stringify()` of the credential.

| Step | Use case |
|---|---|
| Sign in | `StartPasskeySignInUseCase`, `SignInWithPasskeyUseCase` |
| Add a passkey | `StartPasskeyRegistrationUseCase`, `RegisterPasskeyUseCase` |
| Confirm an action | `StartPasskeyConfirmationUseCase`, `ConfirmWithPasskeyUseCase` |
| Manage | `RenamePasskeyUseCase`, `RemovePasskeyUseCase`, `findAllOf()` and `hasAny()` of `PasskeyRepositoryInterface` |
| Set up by a link | `IssuePasskeySetupLinkUseCase`, `StartPasskeySetupUseCase`, `CompletePasskeySetupUseCase` |
| Recover an account | `ResetPasskeysUseCase`, `RevokePasskeySetupLinksUseCase` |
| Delete an account | `RemoveAllPasskeysUseCase` |

```php
$options = $this->startPasskeySignInUseCase->execute('user');
// the browser answers
$signIn = $this->signInWithPasskeyUseCase->execute(new PasskeyAnswer($ticket, $credential), 'user');
$signIn->account;   // your account
$signIn->passkeyId;
```

When one group signs in at more places with different rules, pass the place as the third argument, `$area`. A ticket issued for one is refused in another.

#### Refusals

- `PasskeySignInRefusedException` and `PasskeyAnswerRefusedException` have the reason in the message. Log it, but tell the client the same thing every time, otherwise the answer reveals which accounts exist.
- Only `$unknownPasskey` may be told apart: the browser can then forget a passkey that was removed.
- `$accountRefusal` is the reason your provider gave. When it is an `AuthenticationException` of Symfony, do not rethrow it or put it in the chain of another exception: the firewall finds it there and answers instead of you.
- `UnreadablePasskeyDataException`, `TicketStorageException` and `LockUnavailableException` are failures of the server, leave them a 500.

#### Confirmations

`ConfirmWithPasskeyUseCase` returns a confirmation that works for five minutes, repeatedly. Check it before the sensitive action:

```php
$confirmation = $this->confirmations->find($header, $account->getAccountId());
```

`null` means refuse. A confirmation ends with the passkey that gave it. For another proof, such as a password, use `Confirmations::issue($accountId, 'password:' . $passwordChangedAt)` and compare `$confirmation->proof` yourself.

#### Setup links

A link replaces **every** passkey of the account. A refused answer leaves it usable. A device that still holds a passkey of the account refuses to make another one, for such a device use `ResetPasskeysUseCase`, which removes them first. Once one is used, all other links of the account are gone, and so they are after `RevokePasskeySetupLinksUseCase`: call it whenever you end the sessions of an account, for example after a change of the password or the e-mail.

With `setup_url` there is a command for the first passkey and for a lost one. It removes the passkeys of the account and prints a link:

```bash
bin/console account-security:passkey:reset user 42
```

#### Transactions

Changes to the passkeys of one account wait for each other. When the account is an entity, its row is locked and **read again, so its unsaved changes are lost**. It has to belong to the default entity manager, a detached one is refused with a `DetachedAccountException`. In a transaction of your own, which has to be `TransactionInterface::run()` of `symfony-core`, call the use case first and change the account after it. For an account that is not an entity do not call the use cases in a transaction of your own, its lock ends before your commit.

`RemoveAllPasskeysUseCase` does not call `onPasskeyChange()`. There is no foreign key to the accounts, so call it when you delete one.

### Testing the application

`Pierotto\AccountSecurity\Testing\SoftwareAuthenticator` stands in for a browser with a device in your tests. Its keys and signatures are real, so nothing of the bundle has to be replaced. **It is for tests only**: it is not a service and no code outside your tests should use it.

```php
$device = new SoftwareAuthenticator('https://www.example.com', 'example.com'); // origin and rp_id

$options = $this->startPasskeyRegistrationUseCase->execute($user);
$this->registerPasskeyUseCase->execute($user, new NewPasskey($options->ticket, $device->register($options->options), 'Phone'));

$options = $this->startPasskeySignInUseCase->execute('user');
$signIn = $this->signInWithPasskeyUseCase->execute(new PasskeyAnswer($options->ticket, $device->sign($options->options)), 'user');
```

Both methods take the options as JSON and return the credential as JSON. When your API returns the options as an object, give the device `json_encode()` of it. It signs with the passkey added last, from those in `allowCredentials` when the server names any. Unlike a real device it ignores `excludeCredentials` and registers another passkey.

Change a property before the next answer to get another device:

| Property | Default | Meaning |
|---|---|---|
| `origin`, `rpId` | of the constructor | Change them for an answer from another site. |
| `userVerified` | `true` | `false` when the device did not ask for a fingerprint or a PIN. The bundle refuses such an answer. |
| `userPresent` | `true` | `false` when nobody touched the device. |
| `backupEligible`, `backedUp` | `false` | Set both to `true`, and `countsSignatures` to `false`, for a synced passkey, such as one of iCloud or Google. |
| `countsSignatures` | `true` | `false` keeps the counter at zero. |
| `selfAttestation` | `false` | `true` registers with a `packed` self attestation. |
| `algorithm` | `ES256` | `ESP256` declares the same key as -9 instead of -7. Set it before `register()`. |

A passkey stored earlier, for example one [taken over from another table](#taking-over-passkeys-from-another-table), signs when the test knows its private key, the secret number of a P-256 key in hexadecimal:

```php
$device->hold($credentialId, $privateKey, $userHandle, counter: 1);
```

The id and the user handle are base64url without padding, as they are stored. The counter must not be lower than the stored one, and `backupEligible` has to be the same as in the stored passkey, otherwise the sign-in is refused.

### Taking over passkeys from another table

This works for a table with the record of `web-auth/webauthn-lib` 5 as JSON and with ids and handles as base64url without padding. `rp_id` has to stay the same. The credentials are copied as they are, and the old table stays, so passkeys work during the whole deploy.

Ids are read as a UUID. A ULID has the same 16 bytes, so it can be copied too, and `findOneOf()` accepts both forms. The serializer prints it as a ULID again with `uid_normalization_format: base32`.

**1. Copy the table** in the migration that creates `account_passkeys`. When the old table names the group and the number of the owner:

```sql
INSERT INTO account_passkeys (id, account_group, account_id, user_handle, credential_id, credential, name, last_used_at, created_at)
SELECT source.id, source.section, source.user_id, source.user_handle, source.credential_id, source.credential, source.name, source.last_used_at, source.created_at
FROM passkeys source
LEFT JOIN account_passkeys target ON target.id = source.id
WHERE target.id IS NULL;
```

When it has a foreign key to the only table of accounts, choose the name of the group:

```sql
INSERT INTO account_passkeys (id, account_group, account_id, user_handle, credential_id, credential, name, last_used_at, created_at)
SELECT source.uuid, 'user', source.user_id, source.user_handle, source.credential_id, source.credential, source.name, source.last_used_at, source.created_at
FROM passkeys source
LEFT JOIN account_passkeys target ON target.id = source.uuid
WHERE target.id IS NULL;
```

**2. Catch up right after the switch.** Until the new version runs, the old one still adds and removes passkeys in the old table. Write down when the copy started and finished, in the timezone of the application, and wait until the last server switched. Without the first query a passkey removed in between, perhaps of a stolen phone, would work again.

```sql
SET @copy_started_at = '2027-01-15 10:00:00', @copy_finished_at = '2027-01-15 10:00:05';

DELETE target FROM account_passkeys target
LEFT JOIN passkeys source ON source.id = target.id -- or source.uuid
WHERE source.id IS NULL AND (target.created_at IS NULL OR target.created_at <= @copy_finished_at);
```

Then run the query of the first step once more with `AND source.created_at >= @copy_started_at` at its end. Do not leave the condition out: it would bring back passkeys removed in the new version.

**3. Drop the old table** in a later release. Until then the previous version can be deployed again, but it does not know the passkeys added since, and those removed since work in it again.

Setup links and tickets issued by the previous code stop working.

## Two-factor authentication

```bash
composer require scheb/2fa-totp symfony/rate-limiter
```

Codes are the usual ones of authenticator apps: 6 digits, 30 seconds, SHA-1. `scheb/2fa-totp` calculates them, its bundle is needed only for [a sign-in by scheb](#sign-in-with-a-code). When you do not use it, remove `SchebTwoFactorBundle` from `config/bundles.php`, where Symfony Flex may have added it.

```yaml
# config/packages/account_security.yaml
account_security:
    two_factor:
        issuer: Example
        leeway: 1
        limiter: two_factor_code
        backup_code_key: '%env(base64:BACKUP_CODE_KEY)%'

framework:
    rate_limiter:
        two_factor_code:
            policy: sliding_window
            limit: 5
            interval: '15 minutes'
            cache_pool: two_factor.limiter.cache
    cache:
        prefix_seed: my_app
        pools:
            two_factor.limiter.cache:
                adapter: cache.adapter.redis
```

All servers have to share the pool of the limiter and a deploy must not clear it. Otherwise every server counts its own attempts and a deploy gives them back.

A pool in the database, `cache.adapter.doctrine_dbal`, needs care: on the connection of the entities a rollback gives the spent attempts back too. Best give the pool a connection of its own. Without one, call `confirm()` only the way [Setup](#setup) shows, with the refusal thrown after the transaction, and create the table of the pool in a migration: inside a transaction Symfony does not create it on MariaDB, and without it no attempt is counted.

| Option | Meaning |
|---|---|
| `issuer` | Name of the site in the app, without a colon. |
| `leeway` | **Seconds**, not time steps, 0 to 29. How much the clock of the phone may differ. With 1 a code works from a second before its 30 seconds to a second after them, with 10 ten seconds on both sides. It is the same as `leeway` of `scheb/2fa-bundle`. |
| `limiter` | Name of a limiter in `framework.rate_limiter`. Every place that asks for a code has to share it. When its cache does not work, Symfony lets attempts through. |
| `backup_code_key` | At least 32 random bytes, for example from `openssl rand -base64 32`. An empty or a short one ends with an `InvalidBackupCodeKeyException`. **Backup codes stop working when it changes.** |
| `legacy_backup_code_hashers` | Services for [codes issued earlier](#taking-over-backup-codes). |

### The account

The state is kept by an entity of the application, usually the user:

```php
use Pierotto\AccountSecurity\TwoFactor\Domain\Model\TwoFactorAccountInterface;
use Pierotto\AccountSecurity\TwoFactor\Domain\ValueObject\TwoFactorState;

class User implements TwoFactorAccountInterface
{
    #[ORM\Column(nullable: true)]
    private ?string $totpSecret = null;

    #[ORM\Column(nullable: true)]
    private ?int $totpTimeStep = null;

    /** @var list<string> */
    #[ORM\Column]
    private array $backupCodes = [];

    // getAccountId() and getTwoFactorName(), the latter is what the app shows, without a colon

    public function getTwoFactorState(): ?TwoFactorState
    {
        return null === $this->totpSecret ? null : new TwoFactorState($this->totpSecret, $this->totpTimeStep, $this->backupCodes);
    }

    public function setTwoFactorState(?TwoFactorState $state): void
    {
        $this->totpSecret = $state?->secret;
        $this->totpTimeStep = $state?->lastTimeStep;
        $this->backupCodes = $state->backupCodeHashes ?? [];
    }

    /**
     * The user is saved in the session, where the secret and the codes do not belong.
     */
    public function __serialize(): array
    {
        $data = (array) $this;
        unset($data["\0" . self::class . "\0totpSecret"], $data["\0" . self::class . "\0backupCodes"]);

        return $data;
    }
}
```

Save all three values. Without the time step a code works repeatedly until it expires.

#### What stays in the application

- **Encrypting the secret** in the database. Whoever reads it can generate codes, the bundle hands it over as plain text.
- **The secret between the two steps** of the setup. Keep it on the server, in the session or in a column of its own, or in a signed ticket. Never take a plain one from the client.
- **Who may change it.** Ask for the password, a code or a [confirmation](#confirmations) before a setup, new backup codes and turning it off.
- **Sessions.** End the others whenever two-factor authentication is turned on, moved or turned off.
- **E-mails and the audit log**, and a limit of requests per IP address.

### Setup

```php
$setup = $this->twoFactorEnrolment->start($user);
// keep $setup->secret, show it and a QR code of $setup->provisioningUri
```

`confirm()`, `regenerateBackupCodes()` and `disable()` change the account and do not save it, so that you can end the sessions in the same transaction. The account given to `run()` is locked and read again, a code used at the same time is not forgotten:

```php
$result = $this->transaction->run(function () use ($user, $secret, $code): array|InvalidTwoFactorCodeException|TwoFactorCodeAlreadyUsedException {
    try {
        $backupCodes = $this->twoFactorEnrolment->confirm($user, $secret, $code);
    } catch (InvalidTwoFactorCodeException|TwoFactorCodeAlreadyUsedException $refusal) {
        return $refusal;
    }

    $this->sessionEnder->end($user);

    return $backupCodes;
}, $user);

if ($result instanceof \Throwable) {
    throw $result;
}

$backupCodes = $result;
```

Return these two refusals from `run()` and throw them after it, outside any other transaction. With the limiter [in the same database](#two-factor-authentication) a rollback would give the attempt back and codes could be tried without a limit. A returned refusal commits the transaction and saves every pending change, so change nothing before `confirm()`, not even before `run()`.

Then forget the secret kept between the steps, it is the live one now. Show the backup codes, they cannot be read later. Any other exception, such as `TooManyTwoFactorAttemptsException`, leaves `run()` by itself and detaches the entities, load them again before you go on.

### Verifying a code

```php
$this->twoFactorCodeVerifier->verify($user, $code);
```

It accepts a code of the app or a backup code, spends it and saves that. Use it at every place that asks for a code. Inside an open transaction it throws an `OpenTransactionException`: after a rollback the code would work again. Verify first, then start yours.

| Exception | Meaning |
|---|---|
| `InvalidTwoFactorCodeException` | Wrong code, or the account does not have two-factor authentication. |
| `TwoFactorCodeAlreadyUsedException` | The code of the app was used, wait for the next one. |
| `TooManyTwoFactorAttemptsException` | No code was looked at. `$retryAfter` says when to try again. |
| `InvalidTwoFactorSecretException`, `DetachedAccountException`, `OpenTransactionException`, `LockUnavailableException` | Failures of the server, leave them a 500. |

An attempt is spent before the code is looked at, and only a right code gives the attempts back. The limit belongs to the account, so whoever knows the password can use it up and keep the owner out until it renews. Tell the owner about it, a new password or a passkey ends that.

### Sign-in with a code

**With `scheb/2fa-bundle`**, in a firewall with a session. After the password the firewall waits for the code, and this provider checks it:

```php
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
```

`getFormRenderer()` is called only for the page of scheb, return a `DefaultTwoFactorFormRenderer` when you use it.

```yaml
# config/packages/scheb_2fa.yaml
scheb_two_factor:
    security_tokens:
        - Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken # json_login, form_login

# config/packages/security.yaml
security:
    firewalls:
        main:
            two_factor:
                check_path: /2fa
                post_only: true
                auth_code_parameter_name: code
                prepare_on_login: true
                prepare_on_access_denied: true
```

The firewall needs a `logout`, scheb fails without it. Do not turn on `totp`, `google`, `backup_codes` nor `code_reuse_cache` of scheb, and no throttling of your own for the code: a code would be checked at two places and an attempt spent twice.

**A token whose exact class is not in `security_tokens` gets in without the code.** The one above is made by `json_login` and `form_login`. An authenticator of your own makes a `PostAuthenticationToken` by default: when it checks a password, add that class, when it checks a passkey, leave it out. When you have both, let the one for the password return a token class of its own in `createToken()` and list that one. Test that the password alone does not open the account.

**Without it**, for example with JWT. After the password return a ticket instead of the session:

1. The password is right and `getTwoFactorState()` is not null: issue a short-lived ticket with the account, and bind it to the password or the session version. It must not work as an access token.
2. The client sends the ticket and the code. Load the account of the ticket, check once more that it may sign in, and call `verify()`.
3. Issue the session.

### Taking over backup codes

An app that is set up keeps working: put its secret and the last used time step, or null, into the state.

The bundle accepts codes with its own hash. Those the application issued earlier need a service in `legacy_backup_code_hashers`, which hashes a code the old way. It gets the code as the user typed it, and the same code has to give the same hash. New codes always get the hash of the bundle.

#### From SHA-256

Codes stored as a SHA-256 of the code in lower case without spaces and dashes can be converted without knowing them. Do it in two releases, all codes work the whole time.

**1. The first release** turns on the bundle and accepts the old hashes. Nothing is converted yet:

```php
final class Sha256BackupCodeHasher implements BackupCodeHasherInterface
{
    public function hash(#[\SensitiveParameter] string $code): string
    {
        return \hash('sha256', \strtolower((string) \preg_replace('/[\s-]+/u', '', $code)));
    }
}
```

```yaml
# config/packages/account_security.yaml
account_security:
    two_factor:
        legacy_backup_code_hashers:
            - App\Security\Sha256BackupCodeHasher
```

**2. The next release** converts what is left and keeps the hasher. The first release accepts the converted codes too, so it may run during the migration and you can go back to it. Turn on services in migrations and register the directory with them as services with `autoconfigure`:

```yaml
# config/packages/doctrine_migrations.yaml
doctrine_migrations:
    enable_service_migrations: true
```

```php
final class ConvertBackupCodes extends AbstractMigration
{
    public function __construct(
        Connection $connection,
        LoggerInterface $logger,
        private readonly HmacBackupCodeHasher $hasher,
    ) {
        parent::__construct($connection, $logger);
    }

    public function up(Schema $schema): void
    {
        // The lock is needed: the application still runs, and a code it spends meanwhile would come back.
        /** @var array<int, string> $codesById */
        $codesById = $this->connection->fetchAllKeyValue('SELECT id, backup_codes FROM user WHERE JSON_LENGTH(backup_codes) > 0 FOR UPDATE');

        foreach ($codesById as $id => $codes) {
            /** @var list<string> $hashes */
            $hashes = \json_decode($codes, true, flags: \JSON_THROW_ON_ERROR);
            $converted = $this->hasher->convertSha256($hashes);
            // Not by the connection, a dry run would save it.
            $this->addSql('UPDATE user SET backup_codes = ? WHERE id = ?', [\json_encode($converted, \JSON_THROW_ON_ERROR), $id]);
        }
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException();
    }
}
```

A converted hash starts with `hmac:` and is skipped, so nothing happens when the migration runs again. The lock keeps a code used during the migration from coming back.

**3. Remove the hasher** in a release after that one.

- **Do not put the second release off.** Until then the database holds plain digests, and a short code can be guessed from them when the database is stolen.
- **There is no way back before the first release for backup codes.** The version without the bundle does not know the codes the bundle issued, and after the migration it knows none. Codes of the app work in it.

#### From another hash

A hash under another key, for example, cannot be converted. Keep its service in `legacy_backup_code_hashers` until nobody has the old codes. Salted hashes, such as those of `password_hash()`, are not supported, their owners need new codes.
