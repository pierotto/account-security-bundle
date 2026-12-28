<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Tests\Double;

use Pierotto\AccountSecurity\TwoFactor\Domain\BackupCode\BackupCodeHasherInterface;

/**
 * Lets a test do something in the middle of a verification, while the row of the account is locked.
 */
final class PausingBackupCodeHasher implements BackupCodeHasherInterface
{
    public ?\Closure $pause = null;

    public function hash(#[\SensitiveParameter] string $code): string
    {
        $pause = $this->pause;
        $this->pause = null;
        if (null !== $pause) {
            $pause();
        }

        return new Sha256BackupCodeHasher()->hash($code);
    }
}
