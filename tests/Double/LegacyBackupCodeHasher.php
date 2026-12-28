<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Tests\Double;

use Pierotto\AccountSecurity\TwoFactor\Domain\BackupCode\BackupCodeHasherInterface;

/**
 * Codes of another shape under another key: XXXX-XXXX in upper case.
 */
final class LegacyBackupCodeHasher implements BackupCodeHasherInterface
{
    public function hash(#[\SensitiveParameter] string $code): string
    {
        $code = \strtoupper((string) \preg_replace('/[\s-]+/u', '', $code));

        return \hash_hmac('sha256', \substr($code, 0, 4) . '-' . \substr($code, 4), 'old key');
    }
}
