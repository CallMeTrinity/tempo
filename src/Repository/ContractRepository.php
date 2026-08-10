<?php

namespace App\Repository;

use App\Entity\Contract;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Contract>
 */
class ContractRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Contract::class);
    }

    /**
     * Contrats d'un utilisateur, du plus ancien au plus récent.
     *
     * @return Contract[]
     */
    public function findByUserChronological(User $user): array
    {
        return $this->createQueryBuilder('c')
            ->andWhere('c.user = :user')
            ->setParameter('user', $user)
            ->orderBy('c.startDate', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Contrat couvrant une date donnée (au plus un, cf. Contract::validateNoOverlap).
     */
    public function findOneCovering(User $user, \DateTimeInterface $date): ?Contract
    {
        $day = \DateTime::createFromInterface($date);
        $day->setTime(0, 0);

        return $this->createQueryBuilder('c')
            ->andWhere('c.user = :user')
            ->andWhere('c.startDate <= :day')
            ->andWhere('c.endDate IS NULL OR c.endDate >= :day')
            ->setParameter('user', $user)
            ->setParameter('day', $day)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
