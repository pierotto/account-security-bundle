<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\TwoFactor\Application\BackupCode;

use Pierotto\AccountSecurity\TwoFactor\Domain\BackupCode\BackupCodeHasherInterface;
use Pierotto\AccountSecurity\TwoFactor\Domain\ValueObject\TwoFactorState;

final readonly class BackupCodes
{
    private const int COUNT = 10;

    private const int LENGTH = 10;

    /** Without characters that look alike. */
    private const string ALPHABET = 'abcdefghjkmnpqrstuvwxyz23456789';

    /**
     * @param iterable<BackupCodeHasherInterface> $legacyHashers
     */
    public function __construct(
        private BackupCodeHasherInterface $backupCodeHasher,
        private iterable $legacyHashers,
    ) {
    }

    /**
     * @return list<string>
     */
    public function generate(): array
    {
        $codes = [];
        for ($i = 0; $i < self::COUNT; ++$i) {
            $code = '';
            for ($j = 0; $j < self::LENGTH; ++$j) {
                $code .= self::ALPHABET[\random_int(0, \strlen(self::ALPHABET) - 1)];
            }
            $codes[] = $code;
        }

        return $codes;
    }

    /**
     * @param list<string> $codes
     *
     * @return list<string>
     */
    public function hashAll(#[\SensitiveParameter] array $codes): array
    {
        return \array_map($this->backupCodeHasher->hash(...), $codes);
    }

    /**
     * @return TwoFactorState|null the state without the code, null when the account does not hold it
     */
    public function spend(TwoFactorState $state, #[\SensitiveParameter] string $code): ?TwoFactorState
    {
        foreach ([$this->backupCodeHasher, ...$this->legacyHashers] as $hasher) {
            $hash = $hasher->hash($code);
            $remaining = \array_values(\array_filter(
                $state->backupCodeHashes,
                static fn (string $stored): bool => !\hash_equals($stored, $hash),
            ));

            if (\count($remaining) < \count($state->backupCodeHashes)) {
                return $state->withBackupCodeHashes($remaining);
            }
        }

        return null;
    }
}
