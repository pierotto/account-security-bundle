<?php

declare(strict_types=1);

namespace Pierotto\AccountSecurity\Passkey\Infrastructure\Orm\Repository;

use Doctrine\ORM\Query;
use Doctrine\ORM\Query\ResultSetMappingBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Pierotto\AccountSecurity\Passkey\Domain\Model\PasskeyInterface;
use Pierotto\AccountSecurity\Passkey\Domain\Repository\PasskeyRepositoryInterface;
use Pierotto\AccountSecurity\Passkey\Domain\ValueObject\PasskeyCredential;
use Pierotto\AccountSecurity\Passkey\Infrastructure\Orm\Entity\Passkey;
use Pierotto\AccountSecurity\Shared\Domain\ValueObject\AccountId;
use Pierotto\SymfonyCore\Infrastructure\Orm\Repository\AbstractGenericRepository;
use Symfony\Component\Uid\Exception\InvalidArgumentException;
use Symfony\Component\Uid\Uuid;

/**
 * @extends AbstractGenericRepository<PasskeyInterface>
 */
class PasskeyRepository extends AbstractGenericRepository implements PasskeyRepositoryInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Passkey::class);
    }

    public function create(AccountId $accountId, string $name, PasskeyCredential $credential): PasskeyInterface
    {
        return new Passkey($accountId, $name, $credential);
    }

    public function findAllOf(AccountId $accountId): array
    {
        return $this->findBy(
            ['accountGroup' => $accountId->group, 'accountId' => $accountId->id],
            ['createdAt' => 'ASC', 'id' => 'ASC'],
        );
    }

    /**
     * The index is forced because on a small table the optimizer prefers to read all of it. The rows of
     * every account would be locked then, and changes of two accounts would end in a deadlock.
     */
    public function lockAllOf(AccountId $accountId): array
    {
        $mapping = new ResultSetMappingBuilder($this->getEntityManager());
        $mapping->addRootEntityFromClassMetadata(Passkey::class, 'passkey');

        /** @var list<PasskeyInterface> $passkeys */
        $passkeys = $this->getEntityManager()
            ->createNativeQuery(\sprintf(
                'SELECT %s FROM %s passkey FORCE INDEX (%s) WHERE passkey.account_group = :group AND passkey.account_id = :id ORDER BY passkey.created_at, passkey.id FOR UPDATE',
                $mapping->generateSelectClause(),
                Passkey::TABLE,
                Passkey::ACCOUNT_INDEX,
            ), $mapping)
            ->setParameter('group', $accountId->group)
            ->setParameter('id', $accountId->id)
            ->setHint(Query::HINT_REFRESH, true)
            ->getResult();

        return $passkeys;
    }

    public function findOneOf(AccountId $accountId, string $id): ?PasskeyInterface
    {
        try {
            $uuid = Uuid::fromString($id);
        } catch (InvalidArgumentException) {
            return null;
        }

        return $this->findOneBy(['id' => $uuid, 'accountGroup' => $accountId->group, 'accountId' => $accountId->id]);
    }

    public function findOneByCredentialId(string $credentialId): ?PasskeyInterface
    {
        return $this->findOneBy(['credentialId' => $credentialId]);
    }

    public function hasAny(AccountId $accountId): bool
    {
        return 0 < $this->count(['accountGroup' => $accountId->group, 'accountId' => $accountId->id]);
    }
}
