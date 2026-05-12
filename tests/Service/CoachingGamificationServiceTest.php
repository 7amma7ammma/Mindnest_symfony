<?php

namespace App\Tests\Service;

use App\Entity\CoachingRewardProgress;
use App\Entity\Exercise;
use App\Entity\ExerciseProgress;
use App\Entity\User;
use App\Repository\CoachingRewardProgressRepository;
use App\Repository\ExerciseProgressRepository;
use App\Service\CoachingGamificationService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

class CoachingGamificationServiceTest extends TestCase
{
    private function createService(
        CoachingRewardProgressRepository $rewardRepository,
        ExerciseProgressRepository $exerciseProgressRepository,
        EntityManagerInterface $entityManager
    ): CoachingGamificationService {
        return new CoachingGamificationService(
            $rewardRepository,
            $exerciseProgressRepository,
            $entityManager
        );
    }

    private function setPrivateProperty(object $object, string $propertyName, mixed $value): void
    {
        $reflection = new \ReflectionClass($object);

        if (!$reflection->hasProperty($propertyName)) {
            return;
        }

        $property = $reflection->getProperty($propertyName);
        $property->setAccessible(true);
        $property->setValue($object, $value);
    }

    private function createUserWithId(int $id): User
    {
        $user = new User();
        $this->setPrivateProperty($user, 'id', $id);

        return $user;
    }

    private function createExerciseWithDifficulty(string $difficulty): Exercise
    {
        $exercise = new Exercise();

        if (method_exists($exercise, 'setDifficultyLevel')) {
            $exercise->setDifficultyLevel($difficulty);
        } else {
            $this->setPrivateProperty($exercise, 'difficultyLevel', $difficulty);
        }

        return $exercise;
    }

    private function createProgress(User $user, int $xp = 0, array $badges = []): CoachingRewardProgress
    {
        $progress = new CoachingRewardProgress();

        $progress
            ->setUser($user)
            ->setXp($xp)
            ->setUnlockedBadges($badges)
            ->setCreatedAt(new \DateTimeImmutable('-1 day'))
            ->setUpdatedAt(new \DateTimeImmutable('-1 day'));

        return $progress;
    }

    public function testAwardExerciseCompletionAwardsXpAndFirstBadge(): void
    {
        $user = $this->createUserWithId(1);
        $exercise = $this->createExerciseWithDifficulty('medium');

        $rewardRepository = $this->createMock(CoachingRewardProgressRepository::class);
        $exerciseProgressRepository = $this->createMock(ExerciseProgressRepository::class);
        $entityManager = $this->createMock(EntityManagerInterface::class);

        $rewardRepository
            ->method('findOneBy')
            ->willReturn(null);

        $exerciseProgressRepository
            ->method('countCompletedForUser')
            ->with(1)
            ->willReturn(1);

        $exerciseProgressRepository
            ->method('countCompletedPlansForUser')
            ->with(1)
            ->willReturn(1);

        $entityManager
            ->expects($this->once())
            ->method('persist')
            ->with($this->isInstanceOf(CoachingRewardProgress::class));

        $entityManager
            ->expects($this->once())
            ->method('flush');

        $service = $this->createService($rewardRepository, $exerciseProgressRepository, $entityManager);

        $result = $service->awardExerciseCompletion(
            $user,
            $exercise,
            ExerciseProgress::STATUS_IN_PROGRESS,
            ExerciseProgress::STATUS_COMPLETED
        );

        $this->assertSame(20, $result['xpEarned']);
        $this->assertSame(20, $result['totalXp']);
        $this->assertSame(1, $result['level']);
        $this->assertCount(1, $result['newBadges']);
        $this->assertSame('calm_starter', $result['newBadges'][0]['key']);
    }

    public function testAwardExerciseCompletionDoesNotRewardWhenNewStatusIsNotCompleted(): void
    {
        $user = $this->createUserWithId(1);
        $exercise = $this->createExerciseWithDifficulty('hard');
        $progress = $this->createProgress($user, 50, ['calm_starter']);

        $rewardRepository = $this->createMock(CoachingRewardProgressRepository::class);
        $exerciseProgressRepository = $this->createMock(ExerciseProgressRepository::class);
        $entityManager = $this->createMock(EntityManagerInterface::class);

        $rewardRepository
            ->method('findOneBy')
            ->willReturn($progress);

        $exerciseProgressRepository
            ->method('countCompletedForUser')
            ->with(1)
            ->willReturn(2);

        $exerciseProgressRepository
            ->method('countCompletedPlansForUser')
            ->with(1)
            ->willReturn(1);

        $entityManager
            ->expects($this->never())
            ->method('persist');

        $entityManager
            ->expects($this->never())
            ->method('flush');

        $service = $this->createService($rewardRepository, $exerciseProgressRepository, $entityManager);

        $result = $service->awardExerciseCompletion(
            $user,
            $exercise,
            ExerciseProgress::STATUS_IN_PROGRESS,
            ExerciseProgress::STATUS_IN_PROGRESS
        );

        $this->assertSame(0, $result['xpEarned']);
        $this->assertSame(50, $result['totalXp']);
        $this->assertSame(2, $result['level']);
        $this->assertSame([], $result['newBadges']);
    }

    public function testAwardExerciseCompletionDoesNotRewardTwiceWhenPreviousStatusWasCompleted(): void
    {
        $user = $this->createUserWithId(1);
        $exercise = $this->createExerciseWithDifficulty('hard');
        $progress = $this->createProgress($user, 80, ['calm_starter', 'focus_builder']);

        $rewardRepository = $this->createMock(CoachingRewardProgressRepository::class);
        $exerciseProgressRepository = $this->createMock(ExerciseProgressRepository::class);
        $entityManager = $this->createMock(EntityManagerInterface::class);

        $rewardRepository
            ->method('findOneBy')
            ->willReturn($progress);

        $exerciseProgressRepository
            ->method('countCompletedForUser')
            ->with(1)
            ->willReturn(3);

        $exerciseProgressRepository
            ->method('countCompletedPlansForUser')
            ->with(1)
            ->willReturn(1);

        $entityManager
            ->expects($this->never())
            ->method('persist');

        $entityManager
            ->expects($this->never())
            ->method('flush');

        $service = $this->createService($rewardRepository, $exerciseProgressRepository, $entityManager);

        $result = $service->awardExerciseCompletion(
            $user,
            $exercise,
            ExerciseProgress::STATUS_COMPLETED,
            ExerciseProgress::STATUS_COMPLETED
        );

        $this->assertSame(0, $result['xpEarned']);
        $this->assertSame(80, $result['totalXp']);
        $this->assertSame(3, $result['level']);
        $this->assertSame([], $result['newBadges']);
    }

    public function testAwardExerciseCompletionUnlocksMultipleBadges(): void
    {
        $user = $this->createUserWithId(1);
        $exercise = $this->createExerciseWithDifficulty('hard');
        $progress = $this->createProgress($user, 100, ['calm_starter']);

        $rewardRepository = $this->createMock(CoachingRewardProgressRepository::class);
        $exerciseProgressRepository = $this->createMock(ExerciseProgressRepository::class);
        $entityManager = $this->createMock(EntityManagerInterface::class);

        $rewardRepository
            ->method('findOneBy')
            ->willReturn($progress);

        $exerciseProgressRepository
            ->method('countCompletedForUser')
            ->with(1)
            ->willReturn(5);

        $exerciseProgressRepository
            ->method('countCompletedPlansForUser')
            ->with(1)
            ->willReturn(2);

        $entityManager
            ->expects($this->once())
            ->method('persist')
            ->with($progress);

        $entityManager
            ->expects($this->once())
            ->method('flush');

        $service = $this->createService($rewardRepository, $exerciseProgressRepository, $entityManager);

        $result = $service->awardExerciseCompletion(
            $user,
            $exercise,
            ExerciseProgress::STATUS_IN_PROGRESS,
            ExerciseProgress::STATUS_COMPLETED
        );

        $this->assertSame(30, $result['xpEarned']);
        $this->assertSame(130, $result['totalXp']);
        $this->assertSame(3, $result['level']);

        $newBadgeKeys = array_column($result['newBadges'], 'key');

        $this->assertContains('focus_builder', $newBadgeKeys);
        $this->assertContains('consistency_hero', $newBadgeKeys);
        $this->assertContains('grounding_explorer', $newBadgeKeys);
    }

    public function testBuildOverviewForUserReturnsCorrectLevelProgressAndBadges(): void
    {
        $user = $this->createUserWithId(1);
        $progress = $this->createProgress($user, 100, ['calm_starter', 'focus_builder']);

        $rewardRepository = $this->createMock(CoachingRewardProgressRepository::class);
        $exerciseProgressRepository = $this->createMock(ExerciseProgressRepository::class);
        $entityManager = $this->createMock(EntityManagerInterface::class);

        $rewardRepository
            ->method('findOneBy')
            ->willReturn($progress);

        $exerciseProgressRepository
            ->method('countCompletedForUser')
            ->with(1)
            ->willReturn(3);

        $exerciseProgressRepository
            ->method('countCompletedPlansForUser')
            ->with(1)
            ->willReturn(1);

        $entityManager
            ->expects($this->never())
            ->method('persist');

        $entityManager
            ->expects($this->never())
            ->method('flush');

        $service = $this->createService($rewardRepository, $exerciseProgressRepository, $entityManager);

        $overview = $service->buildOverviewForUser($user);

        $this->assertSame(100, $overview['xp']);
        $this->assertSame(3, $overview['level']);
        $this->assertSame(20, $overview['currentLevelXp']);
        $this->assertSame(60, $overview['nextLevelXp']);
        $this->assertSame(33, $overview['progressPercent']);
        $this->assertSame(2, $overview['unlockedCount']);
        $this->assertSame(3, $overview['completedExercises']);
        $this->assertSame(1, $overview['completedPlans']);

        $badgeKeys = array_column($overview['badges'], 'key');

        $this->assertContains('calm_starter', $badgeKeys);
        $this->assertContains('focus_builder', $badgeKeys);
        $this->assertContains('consistency_hero', $badgeKeys);
        $this->assertContains('grounding_explorer', $badgeKeys);
    }

    public function testBuildOverviewForUserResetsProgressWhenUserHasNoCompletedExercises(): void
    {
        $user = $this->createUserWithId(1);
        $progress = $this->createProgress($user, 80, ['calm_starter', 'focus_builder']);

        $rewardRepository = $this->createMock(CoachingRewardProgressRepository::class);
        $exerciseProgressRepository = $this->createMock(ExerciseProgressRepository::class);
        $entityManager = $this->createMock(EntityManagerInterface::class);

        $rewardRepository
            ->method('findOneBy')
            ->willReturn($progress);

        $exerciseProgressRepository
            ->method('countCompletedForUser')
            ->with(1)
            ->willReturn(0);

        $exerciseProgressRepository
            ->method('countCompletedPlansForUser')
            ->with(1)
            ->willReturn(0);

        $entityManager
            ->expects($this->once())
            ->method('persist')
            ->with($progress);

        $entityManager
            ->expects($this->once())
            ->method('flush');

        $service = $this->createService($rewardRepository, $exerciseProgressRepository, $entityManager);

        $overview = $service->buildOverviewForUser($user);

        $this->assertSame(0, $overview['xp']);
        $this->assertSame(1, $overview['level']);
        $this->assertSame(0, $overview['unlockedCount']);
        $this->assertSame(0, $overview['completedExercises']);
        $this->assertSame(0, $overview['completedPlans']);
        $this->assertSame([], $progress->getUnlockedBadges());
        $this->assertSame(0, $progress->getXp());
    }
}