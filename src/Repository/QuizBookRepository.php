<?php

namespace App\Repository;

use App\Entity\QuizBook;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<QuizBook>
 */
class QuizBookRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, QuizBook::class);
    }

    /**
     * @return list<QuizBook>
     */
    public function findByQuiz(int $quizId): array
    {
        return $this->createQueryBuilder('qb')
            ->andWhere('qb.quiz = :quiz_id')
            ->setParameter('quiz_id', $quizId)
            ->orderBy('qb.recommendedAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function countByQuiz(int $quizId): int
    {
        return (int) $this->createQueryBuilder('qb')
            ->select('COUNT(qb.id)')
            ->andWhere('qb.quiz = :quiz_id')
            ->setParameter('quiz_id', $quizId)
            ->getQuery()
            ->getSingleScalarResult();
    }
}


