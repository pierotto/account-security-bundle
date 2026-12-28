<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Tests\Double;

use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Reports a failure as the adapters of Symfony do, with `false` and no exception.
 */
final class UnreliableCache extends ArrayAdapter implements ResetInterface
{
    public bool $saves = true;

    public bool $deletes = true;

    /** @var array<string, float> when each saved item expires */
    public array $expiries = [];

    public function save(\Psr\Cache\CacheItemInterface $item): bool
    {
        $expiry = ((array) $item)["\0*\0expiry"] ?? null;
        if (\is_float($expiry)) {
            $this->expiries[$item->getKey()] = $expiry;
        }

        return $this->saves && parent::save($item);
    }

    public function deleteItem(mixed $key): bool
    {
        return $this->deletes && parent::deleteItem($key);
    }
}
