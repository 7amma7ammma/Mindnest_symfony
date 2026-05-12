<?php

namespace App\Repository;

use App\Entity\QuizDiscussionThread;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<QuizDiscussionThread>
 */
class QuizDiscussionThreadRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, QuizDiscussionThread::class);
    }

    /**
     * @return list<QuizDiscussionThread>
     */
    public function findByQuestion(int $questionId, int $limit = 10): array
    {
        return $this->createQueryBuilder('t')
            ->andWhere('t.question = :question_id')
            ->setParameter('question_id', $questionId)
            ->orderBy('t.createdAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function countByQuestion(int $questionId): int
    {
        return (int) $this->createQueryBuilder('t')
            ->select('COUNT(t.id)')
            ->andWhere('t.question = :question_id')
            ->setParameter('question_id', $questionId)
            ->getQuery()
            ->getSingleScalarResult();
    }
}



