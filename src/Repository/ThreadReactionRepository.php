<?php

namespace App\Repository;

use App\Entity\ThreadReaction;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ThreadReaction>
 */
class ThreadReactionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ThreadReaction::class);
    }

    /**
     * @return list<ThreadReaction>
     */
    public function findByReply(int $replyId): array
    {
        return $this->createQueryBuilder('r')
            ->andWhere('r.reply = :reply_id')
            ->setParameter('reply_id', $replyId)
            ->orderBy('r.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function countByType(int $replyId, string $type): int
    {
        return (int) $this->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->andWhere('r.reply = :reply_id')
            ->andWhere('r.type = :type')
            ->setParameter('reply_id', $replyId)
            ->setParameter('type', $type)
            ->getQuery()
            ->getSingleScalarResult();
    }
}


