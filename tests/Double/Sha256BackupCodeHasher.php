<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Tests\Double;

use Pierotto\AccountSecurity\TwoFactor\Domain\BackupCode\BackupCodeHasherInterface;

final class Sha256BackupCodeHasher implements BackupCodeHasherInterface
{
    public function hash(#[\SensitiveParameter] string $code): string
    {
        return \hash('sha256', \strtolower((string) \preg_replace('/[\s-]+/u', '', $code)));
    }
}
