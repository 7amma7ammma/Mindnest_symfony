<?php

namespace App\Tests\Service;

use App\Entity\CoachingPlan;
use App\Entity\Exercise;
use App\Entity\ExerciseProgress;
use App\Entity\User;
use App\Repository\ExerciseProgressRepository;
use App\Service\ExerciseProgressService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

class ExerciseProgressServiceTest extends TestCase
{
    public function testBuildPlanProgressMapAggregatesStatusesPerPlan(): void
    {
        $firstExercise = $this->createExercise(11, 3);
        $secondExercise = $this->createExercise(12, 3);
        $thirdExercise = $this->createExercise(13, 4);

        $firstProgress = (new ExerciseProgress())
            ->setExercise($firstExercise)
            ->setStatus(ExerciseProgress::STATUS_COMPLETED);

        $secondProgress = (new ExerciseProgress())
            ->setExercise($secondExercise)
            ->setStatus(ExerciseProgress::STATUS_IN_PROGRESS);

        $repository = $this->createMock(ExerciseProgressRepository::class);
        $repository
            ->method('findByUserAndExerciseIds')
            ->with(5, [11, 12, 13])
            ->willReturn([$firstProgress, $secondProgress]);

        $service = new ExerciseProgressService(
            $repository,
            $this->createMock(EntityManagerInterface::class)
        );

        $progressMap = $service->buildPlanProgressMap([$firstExercise, $secondExercise, $thirdExercise], 5);

        $this->assertSame(1, $progressMap[3]['completed']);
        $this->assertSame(1, $progressMap[3]['in_progress']);
        $this->assertSame(0, $progressMap[3]['not_started']);
        $this->assertSame(50, $progressMap[3]['percentage']);
        $this->assertSame(1, $progressMap[4]['not_started']);
        $this->assertSame(0, $progressMap[4]['percentage']);
    }

    public function testUpsertStatusCreatesNewProgressWhenNoneExists(): void
    {
        $user = new User();
        $exercise = $this->createExercise(21, 7);
        $this->setPrivateProperty($user, 'id', 8);

        $repository = $this->createMock(ExerciseProgressRepository::class);
        $repository
            ->method('findOneForUserAndExercise')
            ->with(8, 21)
            ->willReturn(null);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager
            ->expects($this->once())
            ->method('persist')
            ->with($this->isInstanceOf(ExerciseProgress::class));
        $entityManager
            ->expects($this->once())
            ->method('flush');

        $service = new ExerciseProgressService($repository, $entityManager);

        $service->upsertStatus($user, $exercise, ExerciseProgress::STATUS_COMPLETED);
    }

    private function createExercise(int $exerciseId, int $planId): Exercise
    {
        $plan = new CoachingPlan();
        $exercise = new Exercise();

        $this->setPrivateProperty($plan, 'planId', $planId);
        $this->setPrivateProperty($exercise, 'exerciseId', $exerciseId);

        $exercise->setCoachingPlan($plan);

        return $exercise;
    }

    private function setPrivateProperty(object $object, string $propertyName, mixed $value): void
    {
        $reflection = new \ReflectionClass($object);
        $property = $reflection->getProperty($propertyName);
        $property->setAccessible(true);
        $property->setValue($object, $value);
    }
}
