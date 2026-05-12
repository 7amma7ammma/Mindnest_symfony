<?php

namespace App\Service;

use App\Entity\CoachingRewardProgress;
use App\Entity\Exercise;
use App\Entity\ExerciseProgress;
use App\Entity\User;
use App\Repository\CoachingRewardProgressRepository;
use App\Repository\ExerciseProgressRepository;
use Doctrine\ORM\EntityManagerInterface;

class CoachingGamificationService
{
    /** @var array<string, array{name:string, description:string}> */
    private const BADGES = [
        'calm_starter' => [
            'name' => 'Calm Starter',
            'description' => 'Completed your first coaching exercise.',
        ],
        'focus_builder' => [
            'name' => 'Focus Builder',
            'description' => 'Completed 3 coaching exercises.',
        ],
        'consistency_hero' => [
            'name' => 'Consistency Hero',
            'description' => 'Completed 5 coaching exercises.',
        ],
        'grounding_explorer' => [
            'name' => 'Grounding Explorer',
            'description' => 'Completed exercises from 2 different coaching plans.',
        ],
    ];

    public function __construct(
        private readonly CoachingRewardProgressRepository $rewardRepository,
        private readonly ExerciseProgressRepository $exerciseProgressRepository,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @return array{
     *   xpEarned:int,
     *   totalXp:int,
     *   level:int,
     *   newBadges:array<int, array{key:string,name:string,description:string}>
     * }
     */
    public function awardExerciseCompletion(User $user, Exercise $exercise, string $previousStatus, string $newStatus): array
    {
        $progress = $this->getOrCreateProgress($user);

        if (
            $newStatus !== ExerciseProgress::STATUS_COMPLETED
            || $previousStatus === ExerciseProgress::STATUS_COMPLETED
        ) {
            $overview = $this->buildOverviewForUser($user);

            return [
                'xpEarned' => 0,
                'totalXp' => $overview['xp'],
                'level' => $overview['level'],
                'newBadges' => [],
            ];
        }

        if ($this->exerciseProgressRepository->countCompletedForUser((int) $user->getId()) <= 1 && $progress->getUnlockedBadges() === []) {
            $progress->setXp(0);
        }

        $xpEarned = $this->resolveExerciseXp($exercise);
        $progress->addXp($xpEarned);

        $earnedBadgeKeys = $progress->getUnlockedBadges();
        $freshBadgeKeys = $this->resolveUnlockedBadgeKeys($user);
        $newBadgeKeys = array_values(array_diff($freshBadgeKeys, $earnedBadgeKeys));

        if ($newBadgeKeys !== []) {
            $progress->setUnlockedBadges(array_merge($earnedBadgeKeys, $newBadgeKeys));
        }

        $now = new \DateTimeImmutable();
        if ($progress->getCreatedAt() === null) {
            $progress->setCreatedAt($now);
        }
        $progress->setUpdatedAt($now);

        $this->entityManager->persist($progress);
        $this->entityManager->flush();

        return [
            'xpEarned' => $xpEarned,
            'totalXp' => $progress->getXp(),
            'level' => $this->resolveLevel($progress->getXp()),
            'newBadges' => array_map(fn (string $key): array => [
                'key' => $key,
                'name' => self::BADGES[$key]['name'],
                'description' => self::BADGES[$key]['description'],
            ], $newBadgeKeys),
        ];
    }

    /**
     * @return array{
     *   xp:int,
     *   level:int,
     *   currentLevelXp:int,
     *   nextLevelXp:int,
     *   progressPercent:int,
     *   badges:array<int, array{key:string,name:string,description:string,unlocked:bool}>,
     *   unlockedCount:int,
     *   completedExercises:int,
     *   completedPlans:int
     * }
     */
    public function buildOverviewForUser(User $user): array
    {
        $progress = $this->getOrCreateProgress($user);
        $completedExercises = $this->exerciseProgressRepository->countCompletedForUser((int) $user->getId());
        $completedPlans = $this->exerciseProgressRepository->countCompletedPlansForUser((int) $user->getId());

        if ($completedExercises === 0 && ($progress->getXp() !== 0 || $progress->getUnlockedBadges() !== [])) {
            $progress
                ->setXp(0)
                ->setUnlockedBadges([])
                ->setUpdatedAt(new \DateTimeImmutable());

            $this->entityManager->persist($progress);
            $this->entityManager->flush();
        }

        $xp = $completedExercises === 0 ? 0 : $progress->getXp();
        $unlockedKeys = $this->resolveUnlockedBadgeKeys($user);
        $level = $this->resolveLevel($xp);
        $levelStart = $this->resolveLevelStartXp($level);
        $levelEnd = $this->resolveLevelStartXp($level + 1);
        $levelSpan = max(1, $levelEnd - $levelStart);
        $currentLevelXp = max(0, $xp - $levelStart);

        return [
            'xp' => $xp,
            'level' => $level,
            'currentLevelXp' => $currentLevelXp,
            'nextLevelXp' => $levelSpan,
            'progressPercent' => (int) floor(($currentLevelXp / $levelSpan) * 100),
            'badges' => array_map(function (string $key) use ($unlockedKeys): array {
                return [
                    'key' => $key,
                    'name' => self::BADGES[$key]['name'],
                    'description' => self::BADGES[$key]['description'],
                    'unlocked' => in_array($key, $unlockedKeys, true),
                ];
            }, array_keys(self::BADGES)),
            'unlockedCount' => count($unlockedKeys),
            'completedExercises' => $completedExercises,
            'completedPlans' => $completedPlans,
        ];
    }

    private function getOrCreateProgress(User $user): CoachingRewardProgress
    {
        $progress = $this->rewardRepository->findOneBy(['user' => $user]);
        if ($progress !== null) {
            return $progress;
        }

        $now = new \DateTimeImmutable();
        $progress = new CoachingRewardProgress();
        $progress
            ->setUser($user)
            ->setXp(0)
            ->setUnlockedBadges([])
            ->setCreatedAt($now)
            ->setUpdatedAt($now);

        return $progress;
    }

    private function resolveExerciseXp(Exercise $exercise): int
    {
        $difficulty = mb_strtolower(trim((string) $exercise->getDifficultyLevel()));

        return match ($difficulty) {
            'hard' => 30,
            'medium' => 20,
            default => 10,
        };
    }

    /**
     * @return string[]
     */
    private function resolveUnlockedBadgeKeys(User $user): array
    {
        $completedExercises = $this->exerciseProgressRepository->countCompletedForUser((int) $user->getId());
        $completedPlans = $this->exerciseProgressRepository->countCompletedPlansForUser((int) $user->getId());
        $unlocked = [];

        if ($completedExercises >= 1) {
            $unlocked[] = 'calm_starter';
        }

        if ($completedExercises >= 3) {
            $unlocked[] = 'focus_builder';
        }

        if ($completedExercises >= 5) {
            $unlocked[] = 'consistency_hero';
        }

        if ($completedPlans >= 2) {
            $unlocked[] = 'grounding_explorer';
        }

        return $unlocked;
    }

    private function resolveLevel(int $xp): int
    {
        return match (true) {
            $xp >= 220 => 5,
            $xp >= 140 => 4,
            $xp >= 80 => 3,
            $xp >= 30 => 2,
            default => 1,
        };
    }

    private function resolveLevelStartXp(int $level): int
    {
        return match ($level) {
            2 => 30,
            3 => 80,
            4 => 140,
            5 => 220,
            6 => 320,
            default => 0,
        };
    }
}
