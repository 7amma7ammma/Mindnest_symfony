<?php

namespace App\Repository;

use App\Entity\ThreadReply;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ThreadReply>
 */
class ThreadReplyRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ThreadReply::class);
    }

    /**
     * @return list<ThreadReply>
     */
    public function findByThread(int $threadId, int $limit = 50): array
    {
        return $this->createQueryBuilder('r')
            ->andWhere('r.thread = :thread_id')
            ->setParameter('thread_id', $threadId)
            ->orderBy('r.createdAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function countByThread(int $threadId): int
    {
        return (int) $this->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->andWhere('r.thread = :thread_id')
            ->setParameter('thread_id', $threadId)
            ->getQuery()
            ->getSingleScalarResult();
    }
}


