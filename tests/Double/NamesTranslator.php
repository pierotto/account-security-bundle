<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Tests\Double;

use Symfony\Contracts\Translation\TranslatorInterface;
use Webmozart\Assert\Assert;

final class NamesTranslator implements TranslatorInterface
{
    private const array MESSAGES = [
        'en' => ['passkey.user_name' => '%s (Example: administration)', 'passkey.display_name' => '%s, administration'],
        'cs' => ['passkey.user_name' => '%s (Example: administrace)', 'passkey.display_name' => '%s, administrace'],
    ];

    /**
     * @param array<array-key, mixed> $parameters
     */
    public function trans(string $id, array $parameters = [], ?string $domain = null, ?string $locale = null): string
    {
        Assert::string($parameters['name']);

        return \sprintf(self::MESSAGES[$locale ?? $this->getLocale()][$id] ?? $id, $parameters['name']);
    }

    public function getLocale(): string
    {
        return 'en';
    }
}
