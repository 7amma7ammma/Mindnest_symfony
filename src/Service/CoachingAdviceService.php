<?php

namespace App\Service;

use App\Entity\CoachingPlan;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class CoachingAdviceService
{
    public function __construct(private readonly HttpClientInterface $httpClient)
    {
    }

    /**
     * @param array{completed?: int, in_progress?: int, not_started?: int, skipped?: int, total?: int} $progress
     */
    public function getPlanAdvice(CoachingPlan $plan, array $progress): string
    {
        $apiAdvice = $this->fetchAdviceFromApi();
        if ($apiAdvice !== null) {
            return $apiAdvice;
        }

        $completed = (int) ($progress['completed'] ?? 0);
        $inProgress = (int) ($progress['in_progress'] ?? 0);
        $notStarted = (int) ($progress['not_started'] ?? 0);
        $skipped = (int) ($progress['skipped'] ?? 0);
        $total = (int) ($progress['total'] ?? 0);
        $goalText = trim((string) $plan->getGoals());

        if ($total === 0) {
            return 'Start by adding one simple exercise that clearly supports the main goal of this plan, then build the rest around that first win.';
        }

        if ($completed === 0 && $inProgress === 0 && $notStarted > 0) {
            return 'Begin with the easiest exercise in this plan and focus on consistency before intensity.';
        }

        if ($inProgress > 0) {
            return 'You already have momentum here, so finish one in-progress exercise before opening too many new ones.';
        }

        if ($skipped > 0) {
            return 'If you skipped an exercise, revisit it gently and decide whether it needs a simpler version instead of dropping the goal entirely.';
        }

        if ($completed === $total) {
            return 'You completed this plan well, so this is a good moment to reflect on what helped most and repeat the exercises that felt sustainable.';
        }

        if ($goalText !== '') {
            return 'Keep the next step closely tied to this plan goal: ' . $goalText;
        }

        return 'Stay with one meaningful step at a time and let the plan become something steady enough to return to regularly.';
    }

    private function fetchAdviceFromApi(): ?string
    {
        try {
            $response = $this->httpClient->request('GET', 'https://api.adviceslip.com/advice', [
                'timeout' => 4,
                'headers' => [
                    'Accept' => 'application/json',
                ],
            ]);

            $payload = $response->toArray(false);
            $advice = trim((string) ($payload['slip']['advice'] ?? ''));

            return $advice !== '' ? $advice : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
