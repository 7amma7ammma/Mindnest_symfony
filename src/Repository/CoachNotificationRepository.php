<?php

namespace App\Repository;

use App\Entity\CoachNotification;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<CoachNotification>
 */
class CoachNotificationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CoachNotification::class);
    }

    /**
     * @return CoachNotification[]
     */
    public function findRecentForCoach(int $coachId, int $limit = 6): array
    {
        return $this->createQueryBuilder('n')
            ->leftJoin('n.patient', 'patient')->addSelect('patient')
            ->leftJoin('n.plan', 'plan')->addSelect('plan')
            ->andWhere('IDENTITY(n.coach) = :coachId')
            ->setParameter('coachId', $coachId)
            ->orderBy('n.createdAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function countUnreadForCoach(int $coachId): int
    {
        return (int) $this->createQueryBuilder('n')
            ->select('COUNT(n.id)')
            ->andWhere('IDENTITY(n.coach) = :coachId')
            ->andWhere('n.isRead = :isRead')
            ->setParameter('coachId', $coachId)
            ->setParameter('isRead', false)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function markAllAsReadForCoach(int $coachId): int
    {
        return $this->createQueryBuilder('n')
            ->update()
            ->set('n.isRead', ':isRead')
            ->andWhere('IDENTITY(n.coach) = :coachId')
            ->andWhere('n.isRead = :currentlyUnread')
            ->setParameter('isRead', true)
            ->setParameter('coachId', $coachId)
            ->setParameter('currentlyUnread', false)
            ->getQuery()
            ->execute();
    }
}
