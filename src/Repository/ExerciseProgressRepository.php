<?php

namespace App\Repository;

use App\Entity\ExerciseProgress;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ExerciseProgress>
 */
class ExerciseProgressRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ExerciseProgress::class);
    }

    /**
     * @param list<int> $exerciseIds
     * @return ExerciseProgress[]
     */
    public function findByUserAndExerciseIds(int $userId, array $exerciseIds): array
    {
        $exerciseIds = array_values(array_unique($exerciseIds));
        if ($exerciseIds === []) {
            return [];
        }

        return $this->createQueryBuilder('progress')
            ->innerJoin('progress.user', 'user')
            ->innerJoin('progress.exercise', 'exercise')
            ->andWhere('user.id = :userId')
            ->andWhere('exercise.exerciseId IN (:exerciseIds)')
            ->setParameter('userId', $userId)
            ->setParameter('exerciseIds', $exerciseIds)
            ->getQuery()
            ->getResult();
    }

    public function findOneForUserAndExercise(int $userId, int $exerciseId): ?ExerciseProgress
    {
        return $this->createQueryBuilder('progress')
            ->innerJoin('progress.user', 'user')
            ->innerJoin('progress.exercise', 'exercise')
            ->andWhere('user.id = :userId')
            ->andWhere('exercise.exerciseId = :exerciseId')
            ->setParameter('userId', $userId)
            ->setParameter('exerciseId', $exerciseId)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function countCompletedForUser(int $userId): int
    {
        return (int) $this->createQueryBuilder('progress')
            ->select('COUNT(progress.progressId)')
            ->innerJoin('progress.user', 'user')
            ->andWhere('user.id = :userId')
            ->andWhere('progress.status = :status')
            ->setParameter('userId', $userId)
            ->setParameter('status', ExerciseProgress::STATUS_COMPLETED)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function countCompletedPlansForUser(int $userId): int
    {
        return (int) $this->createQueryBuilder('progress')
            ->select('COUNT(DISTINCT plan.planId)')
            ->innerJoin('progress.user', 'user')
            ->innerJoin('progress.exercise', 'exercise')
            ->innerJoin('exercise.coachingPlan', 'plan')
            ->andWhere('user.id = :userId')
            ->andWhere('progress.status = :status')
            ->setParameter('userId', $userId)
            ->setParameter('status', ExerciseProgress::STATUS_COMPLETED)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
