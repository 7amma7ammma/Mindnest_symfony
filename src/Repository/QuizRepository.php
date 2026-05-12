<?php

namespace App\Repository;

use App\Entity\Quiz;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Quiz>
 */
class QuizRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Quiz::class);
    }

    public function countAllQuestions(): int
    {
        return (int) $this->getEntityManager()
            ->createQuery('SELECT COUNT(qq.id) FROM App\Entity\QuizQuestion qq')
            ->getSingleScalarResult();
    }

    /**
     * @return Quiz[]
     */
    public function findForIndex(?string $search = null, string $sort = 'newest'): array
    {
        $qb = $this->createQueryBuilder('q')
            ->leftJoin('q.questions', 'qq')
            ->leftJoin('q.results', 'qr')
            ->addSelect('qq', 'qr');

        if ($search) {
            $qb->andWhere('q.title LIKE :search OR q.category LIKE :search')
                ->setParameter('search', '%' . $search . '%');
        }

        // Always sort pinned quizzes first
        $qb->orderBy('q.pinned', 'DESC');

        if ('oldest' === $sort) {
            $qb->addOrderBy('q.createdAt', 'ASC')
                ->addOrderBy('q.id', 'ASC');
        } elseif ('az' === $sort) {
            $qb->addOrderBy('q.title', 'ASC')
                ->addOrderBy('q.id', 'ASC');
        } elseif ('za' === $sort) {
            $qb->addOrderBy('q.title', 'DESC')
                ->addOrderBy('q.id', 'ASC');
        } else {
            $qb->addOrderBy('q.createdAt', 'DESC')
                ->addOrderBy('q.id', 'DESC');
        }

        return $qb->getQuery()->getResult();
    }
}
