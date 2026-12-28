<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\TwoFactor\Domain\BackupCode;

use Pierotto\AccountSecurity\TwoFactor\Domain\Exception\InvalidBackupCodeHashException;
use Pierotto\AccountSecurity\TwoFactor\Domain\Exception\InvalidBackupCodeKeyException;

/**
 * A backup code is short enough to be guessed from a plain digest in a stolen database, so the hash
 * needs a key that is not there. The digest inside lets hashes stored as a plain SHA-256 be converted
 * without the codes.
 */
final readonly class HmacBackupCodeHasher implements BackupCodeHasherInterface
{
    public const int KEY_MIN_BYTES = 32;

    /** Tells a converted hash from a SHA-256, which has the same length. */
    private const string PREFIX = 'hmac:';

    private string $key;

    /**
     * @throws InvalidBackupCodeKeyException
     */
    public function __construct(#[\SensitiveParameter] string $key)
    {
        if (\strlen($key) < self::KEY_MIN_BYTES) {
            throw new InvalidBackupCodeKeyException();
        }

        $this->key = \hash_hkdf('sha256', $key, info: 'account-security backup codes');
    }

    public function hash(#[\SensitiveParameter] string $code): string
    {
        return $this->hashDigest(\hash('sha256', \strtolower((string) \preg_replace('/[\s-]+/u', '', $code))));
    }

    /**
     * For codes stored as the SHA-256 of the code in lower case without spaces and dashes. Hashes that
     * are converted already stay as they are.
     *
     * @param list<string> $hashes
     *
     * @throws InvalidBackupCodeHashException
     *
     * @return list<string>
     */
    public function convertSha256(array $hashes): array
    {
        return \array_map(fn (string $hash): string => match (1) {
            \preg_match('/^' . self::PREFIX . '[0-9a-f]{64}$/D', $hash) => $hash,
            \preg_match('/^[0-9a-f]{64}$/D', $hash) => $this->hashDigest($hash),
            default => throw new InvalidBackupCodeHashException(),
        }, $hashes);
    }

    private function hashDigest(string $digest): string
    {
        return self::PREFIX . \hash_hmac('sha256', $digest, $this->key);
    }
}
