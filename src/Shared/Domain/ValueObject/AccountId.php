<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Shared\Domain\ValueObject;

use Pierotto\AccountSecurity\Shared\Domain\Exception\InvalidAccountIdException;

/**
 * An account of the application: its group, such as a section with accounts of its own, and its id
 * in that group.
 */
final readonly class AccountId
{
    public const int GROUP_MAX_LENGTH = 32;

    public const int ID_MAX_LENGTH = 64;

    /**
     * @throws InvalidAccountIdException when a part is empty, too long or has other than visible ASCII characters
     */
    public function __construct(
        public string $group,
        public string $id,
    ) {
        if (!self::isValid($group, self::GROUP_MAX_LENGTH) || !self::isValid($id, self::ID_MAX_LENGTH)) {
            throw new InvalidAccountIdException();
        }
    }

    public function equals(self $other): bool
    {
        return $this->group === $other->group && $this->id === $other->id;
    }

    /**
     * For the name of a lock or a key of a cache, which allow fewer characters.
     */
    public function hash(): string
    {
        return \hash('sha256', $this->group . ' ' . $this->id);
    }

    private static function isValid(string $part, int $maxLength): bool
    {
        return \strlen($part) <= $maxLength && 1 === \preg_match('/^[\x21-\x7E]+$/D', $part);
    }
}
