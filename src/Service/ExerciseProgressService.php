<?php

namespace App\Service;

use App\Entity\Exercise;
use App\Entity\ExerciseProgress;
use App\Entity\User;
use App\Repository\ExerciseProgressRepository;
use Doctrine\ORM\EntityManagerInterface;

class ExerciseProgressService
{
    public function __construct(
        private readonly ExerciseProgressRepository $progressRepository,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @param Exercise[] $exercises
     * @return array<int, array{
     *     completed:int,
     *     total:int,
     *     percentage:int,
     *     statuses:array<int,string>,
     *     not_started:int,
     *     in_progress:int,
     *     skipped:int
     * }>
     */
    public function buildPlanProgressMap(array $exercises, ?int $userId): array
    {
        $planProgress = [];
        $exerciseIds = [];

        foreach ($exercises as $exercise) {
            $exerciseId = $exercise->getExerciseId();
            $planId = $exercise->getCoachingPlan()?->getPlanId();

            if ($exerciseId === null || $planId === null) {
                continue;
            }

            $exerciseIds[] = $exerciseId;

            if (!isset($planProgress[$planId])) {
                $planProgress[$planId] = [
                    'completed' => 0,
                    'total' => 0,
                    'percentage' => 0,
                    'statuses' => [],
                    'not_started' => 0,
                    'in_progress' => 0,
                    'skipped' => 0,
                ];
            }

            $planProgress[$planId]['total']++;
            $planProgress[$planId]['statuses'][$exerciseId] = ExerciseProgress::STATUS_NOT_STARTED;
        }

        if ($userId !== null && $exerciseIds !== []) {
            foreach ($this->progressRepository->findByUserAndExerciseIds($userId, $exerciseIds) as $progress) {
                $exercise = $progress->getExercise();
                $exerciseId = $exercise?->getExerciseId();
                $planId = $exercise?->getCoachingPlan()?->getPlanId();

                if ($exerciseId === null || $planId === null || !isset($planProgress[$planId])) {
                    continue;
                }

                $status = $progress->getStatus();
                $planProgress[$planId]['statuses'][$exerciseId] = $status;

                if ($status === ExerciseProgress::STATUS_COMPLETED) {
                    $planProgress[$planId]['completed']++;
                }
            }
        }

        foreach ($planProgress as $planId => $progress) {
            $notStarted = 0;
            $inProgress = 0;
            $completed = 0;
            $skipped = 0;

            foreach ($progress['statuses'] as $status) {
                match ($status) {
                    ExerciseProgress::STATUS_COMPLETED => $completed++,
                    ExerciseProgress::STATUS_IN_PROGRESS => $inProgress++,
                    ExerciseProgress::STATUS_SKIPPED => $skipped++,
                    default => $notStarted++,
                };
            }

            $planProgress[$planId]['completed'] = $completed;
            $planProgress[$planId]['not_started'] = $notStarted;
            $planProgress[$planId]['in_progress'] = $inProgress;
            $planProgress[$planId]['skipped'] = $skipped;
            $planProgress[$planId]['percentage'] = (int) floor(($completed / $progress['total']) * 100);
        }

        return $planProgress;
    }

    public function getStatusForExercise(?int $userId, Exercise $exercise): string
    {
        if ($userId === null || $exercise->getExerciseId() === null) {
            return ExerciseProgress::STATUS_NOT_STARTED;
        }

        return $this->progressRepository
            ->findOneForUserAndExercise($userId, $exercise->getExerciseId())
            ?->getStatus() ?? ExerciseProgress::STATUS_NOT_STARTED;
    }

    public function upsertStatus(User $user, Exercise $exercise, string $status): void
    {
        $progress = $this->progressRepository->findOneForUserAndExercise((int) $user->getId(), (int) $exercise->getExerciseId());

        if ($progress === null) {
            $progress = new ExerciseProgress();
            $progress->setUser($user);
            $progress->setExercise($exercise);
            $this->entityManager->persist($progress);
        }

        $progress->setStatus($status);
        $progress->setUpdatedAt(new \DateTimeImmutable());

        $this->entityManager->flush();
    }
}
