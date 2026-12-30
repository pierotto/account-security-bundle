# account-security-bundle

Public Symfony bundle with passkeys and two-factor authentication. Behaviour is described in `README.md`: every change of it belongs there too.

## Rules

- The repository is public. Never mention the projects that use the package, their clients or their problems, in code, tests, commits, issues or PRs.
- The bundle knows no user, session, HTTP or translation. What an application has to decide goes through `PasskeyAccountInterface`, `PasskeyAccountProviderInterface`, its optional `PasskeyNamesProviderInterface` and `TwoFactorAccountInterface`.
- Passkeys stored by applications must stay valid: never change how `PasskeyCeremony` serializes a credential or what `rp_id` is by default. A change of the table needs a migration described in `README.md`.
- Every change to the passkeys of an account goes through `PasskeyTransaction`. A refusal is returned from it and thrown after it, an exception inside detaches all entities.
- Read passkeys under a lock only with `lockAllOf()`. A locking query that may scan the whole table ends in deadlocks between accounts. A new passkey is inserted before the others are locked.
- A ticket is spent before the answer is checked. Whatever is missing, expired or unreadable in the ticket cache is refused.
- `PasskeyCeremony` is the only place that uses `web-auth/webauthn-lib`. None of its types or exceptions leaves it.
- `src/Testing` is a public API for the tests of applications. Nothing else in `src` uses it, it is never a service, and it needs only packages that `web-auth/webauthn-lib` always installs.
- The SQL in `README.md` is run by `OldTableTest`.
- `scheb/2fa-totp` and `symfony/rate-limiter` are optional. Only `TwoFactor` may use them, only `SchebAuthenticatorApp` and `TotpSecret` use scheb. A test that needs them has `#[Group('two-factor')]`, CI runs the others without the packages.
- An attempt is spent before a code is looked at, in `TwoFactorAttempts`, which every new way to give a code has to use.
- Backup codes issued by applications must stay valid: never change what `HmacBackupCodeHasher` returns for a code.
- The example classes and the configuration of scheb in `README.md` are run by the tests. Change them together with `tests/Double`.
- Clock, transaction, repository, text and numbers come from `symfony-core`, do not write them again.

## Commands

CI runs the tests, PHPStan and the coding standard on every pull request, with the oldest and the newest supported Symfony. Run them locally before opening one; PHP runs in Docker only. Tests that need a database are skipped without `TEST_MARIADB_HOST`, so always start it:

```bash
docker build -t account-security-php .
docker network create account-security-test
docker run -d --rm --name account-security-mariadb --network account-security-test --tmpfs /var/lib/mysql -e MARIADB_ROOT_PASSWORD=test -e MARIADB_DATABASE=test mariadb:11.8
docker run --rm -v "$PWD":/app account-security-php composer update
docker run --rm --network account-security-test -e TEST_MARIADB_HOST=account-security-mariadb -v "$PWD":/app account-security-php composer test
docker run --rm -v "$PWD":/app account-security-php composer phpstan
docker run --rm -v "$PWD":/app account-security-php composer cs-fix
docker rm -f account-security-mariadb && docker network rm account-security-test
```
