<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Tests\Shared;

use PHPUnit\Framework\TestCase;
use Pierotto\AccountSecurity\Shared\Application\Lock\NamedLock;
use Pierotto\AccountSecurity\Shared\Domain\Exception\LockUnavailableException;
use Symfony\Component\Lock\Exception\LockAcquiringException;
use Symfony\Component\Lock\Exception\LockReleasingException;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\PersistingStoreInterface;

final class NamedLockTest extends TestCase
{
    public function testWorkThatIsDoneDoesNotFailWithTheLock(): void
    {
        $store = self::createStub(PersistingStoreInterface::class);
        $store->method('delete')->willThrowException(new LockReleasingException());

        self::assertSame('done', new NamedLock(new LockFactory($store))->run('name', static fn (): string => 'done'));
    }

    public function testWorkDoesNotStartWithoutTheLock(): void
    {
        $store = self::createStub(PersistingStoreInterface::class);
        $store->method('save')->willThrowException(new LockAcquiringException());
        $isStarted = false;

        try {
            new NamedLock(new LockFactory($store))->run('name', static function () use (&$isStarted): void {
                $isStarted = true;
            });
            self::fail('The work started.');
        } catch (LockUnavailableException) {
            self::assertFalse($isStarted);
        }
    }
}
