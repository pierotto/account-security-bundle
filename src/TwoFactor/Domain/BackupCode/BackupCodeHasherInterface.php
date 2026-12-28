<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\TwoFactor\Domain\BackupCode;

/**
 * Implemented by the application only for codes it issued with a hash of its own. The same code has to
 * give the same hash, so a salted one, such as password_hash(), does not work.
 */
interface BackupCodeHasherInterface
{
    /**
     * @param string $code as the user typed it, with any spaces, dashes and case
     */
    public function hash(#[\SensitiveParameter] string $code): string;
}
