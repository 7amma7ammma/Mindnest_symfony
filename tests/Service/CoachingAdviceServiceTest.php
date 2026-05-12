<?php

namespace App\Tests\Service;

use App\Entity\CoachingPlan;
use App\Service\CoachingAdviceService;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

class CoachingAdviceServiceTest extends TestCase
{
    private function createService(HttpClientInterface $httpClient): CoachingAdviceService
    {
        return new CoachingAdviceService($httpClient);
    }

    private function createPlanWithGoals(?string $goals): CoachingPlan
    {
        $plan = new CoachingPlan();

        if (method_exists($plan, 'setGoals')) {
            $plan->setGoals($goals);
        } else {
            $reflection = new \ReflectionClass($plan);

            if ($reflection->hasProperty('goals')) {
                $property = $reflection->getProperty('goals');
                $property->setAccessible(true);
                $property->setValue($plan, $goals);
            }
        }

        return $plan;
    }

    private function createSuccessfulHttpClient(string $advice): HttpClientInterface
    {
        $response = $this->createMock(ResponseInterface::class);

        $response
            ->expects($this->once())
            ->method('toArray')
            ->with(false)
            ->willReturn([
                'slip' => [
                    'advice' => $advice,
                ],
            ]);

        $httpClient = $this->createMock(HttpClientInterface::class);

        $httpClient
            ->expects($this->once())
            ->method('request')
            ->with(
                $this->equalTo('GET'),
                $this->equalTo('https://api.adviceslip.com/advice'),
                $this->arrayHasKey('timeout')
            )
            ->willReturn($response);

        return $httpClient;
    }

    private function createFailingHttpClient(): HttpClientInterface
    {
        $httpClient = $this->createMock(HttpClientInterface::class);

        $httpClient
            ->method('request')
            ->willThrowException(new \RuntimeException('API unavailable'));

        return $httpClient;
    }

    public function testGetPlanAdviceReturnsApiAdviceWhenAvailable(): void
    {
        $httpClient = $this->createSuccessfulHttpClient('Take a small step every day.');
        $service = $this->createService($httpClient);

        $plan = $this->createPlanWithGoals('Reduce stress');

        $result = $service->getPlanAdvice($plan, [
            'completed' => 0,
            'in_progress' => 0,
            'not_started' => 3,
            'skipped' => 0,
            'total' => 3,
        ]);

        $this->assertSame('Take a small step every day.', $result);
    }

    public function testGetPlanAdviceUsesFallbackWhenApiAdviceIsEmpty(): void
    {
        $response = $this->createMock(ResponseInterface::class);

        $response
            ->method('toArray')
            ->with(false)
            ->willReturn([
                'slip' => [
                    'advice' => '',
                ],
            ]);

        $httpClient = $this->createMock(HttpClientInterface::class);

        $httpClient
            ->method('request')
            ->willReturn($response);

        $service = $this->createService($httpClient);
        $plan = $this->createPlanWithGoals('Reduce stress');

        $result = $service->getPlanAdvice($plan, [
            'completed' => 0,
            'in_progress' => 0,
            'not_started' => 3,
            'skipped' => 0,
            'total' => 3,
        ]);

        $this->assertSame(
            'Begin with the easiest exercise in this plan and focus on consistency before intensity.',
            $result
        );
    }

    public function testGetPlanAdviceReturnsStartAdviceWhenTotalIsZero(): void
    {
        $service = $this->createService($this->createFailingHttpClient());
        $plan = $this->createPlanWithGoals('Build confidence');

        $result = $service->getPlanAdvice($plan, [
            'completed' => 0,
            'in_progress' => 0,
            'not_started' => 0,
            'skipped' => 0,
            'total' => 0,
        ]);

        $this->assertSame(
            'Start by adding one simple exercise that clearly supports the main goal of this plan, then build the rest around that first win.',
            $result
        );
    }

    public function testGetPlanAdviceReturnsBeginAdviceWhenNothingStartedYet(): void
    {
        $service = $this->createService($this->createFailingHttpClient());
        $plan = $this->createPlanWithGoals('Improve focus');

        $result = $service->getPlanAdvice($plan, [
            'completed' => 0,
            'in_progress' => 0,
            'not_started' => 4,
            'skipped' => 0,
            'total' => 4,
        ]);

        $this->assertSame(
            'Begin with the easiest exercise in this plan and focus on consistency before intensity.',
            $result
        );
    }

    public function testGetPlanAdviceReturnsMomentumAdviceWhenExerciseIsInProgress(): void
    {
        $service = $this->createService($this->createFailingHttpClient());
        $plan = $this->createPlanWithGoals('Stay calm');

        $result = $service->getPlanAdvice($plan, [
            'completed' => 1,
            'in_progress' => 2,
            'not_started' => 1,
            'skipped' => 0,
            'total' => 4,
        ]);

        $this->assertSame(
            'You already have momentum here, so finish one in-progress exercise before opening too many new ones.',
            $result
        );
    }

    public function testGetPlanAdviceReturnsSkippedExerciseAdvice(): void
    {
        $service = $this->createService($this->createFailingHttpClient());
        $plan = $this->createPlanWithGoals('Manage anxiety');

        $result = $service->getPlanAdvice($plan, [
            'completed' => 2,
            'in_progress' => 0,
            'not_started' => 1,
            'skipped' => 1,
            'total' => 4,
        ]);

        $this->assertSame(
            'If you skipped an exercise, revisit it gently and decide whether it needs a simpler version instead of dropping the goal entirely.',
            $result
        );
    }

    public function testGetPlanAdviceReturnsCompletionAdviceWhenPlanIsCompleted(): void
    {
        $service = $this->createService($this->createFailingHttpClient());
        $plan = $this->createPlanWithGoals('Practice mindfulness');

        $result = $service->getPlanAdvice($plan, [
            'completed' => 3,
            'in_progress' => 0,
            'not_started' => 0,
            'skipped' => 0,
            'total' => 3,
        ]);

        $this->assertSame(
            'You completed this plan well, so this is a good moment to reflect on what helped most and repeat the exercises that felt sustainable.',
            $result
        );
    }

    public function testGetPlanAdviceReturnsGoalBasedAdviceWhenGoalExists(): void
    {
        $service = $this->createService($this->createFailingHttpClient());
        $plan = $this->createPlanWithGoals('Improve emotional balance');

        $result = $service->getPlanAdvice($plan, [
            'completed' => 1,
            'in_progress' => 0,
            'not_started' => 2,
            'skipped' => 0,
            'total' => 4,
        ]);

        $this->assertSame(
            'Keep the next step closely tied to this plan goal: Improve emotional balance',
            $result
        );
    }

    public function testGetPlanAdviceReturnsDefaultAdviceWhenNoOtherConditionMatches(): void
    {
        $service = $this->createService($this->createFailingHttpClient());
        $plan = $this->createPlanWithGoals('');

        $result = $service->getPlanAdvice($plan, [
            'completed' => 1,
            'in_progress' => 0,
            'not_started' => 2,
            'skipped' => 0,
            'total' => 4,
        ]);

        $this->assertSame(
            'Stay with one meaningful step at a time and let the plan become something steady enough to return to regularly.',
            $result
        );
    }
}