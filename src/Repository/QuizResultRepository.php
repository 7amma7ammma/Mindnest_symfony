<?php

namespace App\Repository;

use App\Entity\QuizResult;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<QuizResult>
 */
class QuizResultRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, QuizResult::class);
    }

    /**
     * @return list<QuizResult>
     */
    public function findDistinctParticipantsForQuiz(int $quizId, int $excludeUserId = 0): array
    {
        $qb = $this->createQueryBuilder('r')
            ->innerJoin('r.user', 'u')
            ->andWhere('r.quiz = :quizId')
            ->setParameter('quizId', $quizId)
            ->orderBy('r.completedAt', 'DESC')
            ->addOrderBy('r.id', 'DESC');

        if ($excludeUserId > 0) {
            $qb->andWhere('u.id <> :excludeUserId')
                ->setParameter('excludeUserId', $excludeUserId);
        }

        return $qb->getQuery()->getResult();
    }
}
