<?php

namespace App\Repository;

use App\Entity\FavoritePlan;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<FavoritePlan>
 */
class FavoritePlanRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, FavoritePlan::class);
    }

    /**
     * @return int[]
     */
    public function findPlanIdsForUser(int $userId): array
    {
        $rows = $this->createQueryBuilder('f')
            ->select('IDENTITY(f.plan) AS planId')
            ->andWhere('IDENTITY(f.user) = :userId')
            ->setParameter('userId', $userId)
            ->orderBy('f.createdAt', 'DESC')
            ->getQuery()
            ->getScalarResult();

        return array_map(static fn (array $row): int => (int) $row['planId'], $rows);
    }

    public function findOneForUserAndPlan(int $userId, int $planId): ?FavoritePlan
    {
        return $this->createQueryBuilder('f')
            ->andWhere('IDENTITY(f.user) = :userId')
            ->andWhere('IDENTITY(f.plan) = :planId')
            ->setParameter('userId', $userId)
            ->setParameter('planId', $planId)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @param int[] $planIds
     * @return array<int,int>
     */
    public function findFavoriteCountsForPlanIds(array $planIds): array
    {
        $planIds = array_values(array_unique(array_filter(array_map('intval', $planIds))));
        if ($planIds === []) {
            return [];
        }

        $rows = $this->createQueryBuilder('f')
            ->select('IDENTITY(f.plan) AS planId, COUNT(IDENTITY(f.user)) AS favoriteCount')
            ->andWhere('IDENTITY(f.plan) IN (:planIds)')
            ->setParameter('planIds', $planIds)
            ->groupBy('f.plan')
            ->getQuery()
            ->getScalarResult();

        $counts = [];
        foreach ($rows as $row) {
            $counts[(int) $row['planId']] = (int) $row['favoriteCount'];
        }

        return $counts;
    }
}
