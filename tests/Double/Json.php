<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Tests\Double;

use Webmozart\Assert\Assert;

/**
 * Reads and changes one value of a JSON text by the path to it.
 */
final class Json
{
    public static function get(string $json, string|int ...$path): mixed
    {
        $value = \json_decode($json, true, flags: \JSON_THROW_ON_ERROR);
        foreach ($path as $key) {
            Assert::isArray($value);
            $value = $value[$key] ?? null;
        }

        return $value;
    }

    public static function text(string $json, string|int ...$path): string
    {
        $value = self::get($json, ...$path);
        Assert::string($value);

        return $value;
    }

    /**
     * @return array<mixed>
     */
    public static function column(string $json, string $list, string $key): array
    {
        $rows = self::get($json, $list);
        Assert::isArray($rows);

        return \array_column($rows, $key);
    }

    /**
     * @param array<string, mixed> $changes
     */
    public static function with(string $json, array $changes, ?string $object = null): string
    {
        $value = self::get($json);
        Assert::isArray($value);

        if (null === $object) {
            $value = [...$value, ...$changes];
        } else {
            Assert::isArray($value[$object]);
            $value[$object] = [...$value[$object], ...$changes];
        }

        return \json_encode($value, \JSON_THROW_ON_ERROR);
    }
}
