<?php

namespace App\Service;

use App\Entity\Journal;
use App\Entity\QuizResult;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

class PredictiveAnalysisService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {}

    /**
     * Analyze user patterns and predict emotions for next N days
     *
     * @return list<array{
     *     date:string,
     *     dayOfWeek:string,
     *     predictedMood:string,
     *     confidence:int,
     *     reason:list<string>
     * }>
     */
    public function predictEmotions(User $user, int $daysAhead = 7): array
    {
        $pastEntries = $this->getPastEntries($user, 60);
        $pastQuizResults = $this->getPastQuizResults($user, 60);
        $signals = $this->buildMoodSignals($pastEntries, $pastQuizResults);

        if (count($signals) < 1) {
            return [];
        }

        $patterns = $this->analyzePatterns($pastEntries, $signals, $pastQuizResults);
        $predictions = $this->generatePredictions($patterns, $daysAhead);

        return $predictions;
    }

    /**
     * Get past journal entries for analysis
     *
     * @return list<Journal>
     */
    private function getPastEntries(User $user, int $days): array
    {
        $startDate = new \DateTimeImmutable("now -{$days} days");

        return $this->entityManager->createQueryBuilder()
            ->select('j')
            ->from('App\Entity\Journal', 'j')
            ->where('j.user = :user')
            ->andWhere('j.date >= :startDate')
            ->setParameter('user', $user)
            ->setParameter('startDate', $startDate)
            ->orderBy('j.date', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Get past quiz results for analysis
     *
     * @return list<QuizResult>
     */
    private function getPastQuizResults(User $user, int $days): array
    {
        $startDate = new \DateTimeImmutable("now -{$days} days");

        return $this->entityManager->createQueryBuilder()
            ->select('r', 'label')
            ->from(QuizResult::class, 'r')
            ->leftJoin('r.reflectionLabel', 'label')
            ->where('r.user = :user')
            ->andWhere('r.completedAt >= :startDate')
            ->setParameter('user', $user)
            ->setParameter('startDate', $startDate)
            ->orderBy('r.completedAt', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Build a unified timeline of mood signals from journals and quizzes
     *
     * @param list<Journal> $entries
     * @param list<QuizResult> $quizResults
     * @return list<array{
     *     source:'journal'|'quiz',
     *     date:\DateTimeInterface,
     *     mood:string,
     *     score:float,
     *     reflectionType?:string|null
     * }>
     */
    private function buildMoodSignals(array $entries, array $quizResults): array
    {
        $signals = [];

        foreach ($entries as $entry) {
            $date = $entry->getDate();
            if ($date === null) {
                continue;
            }

            $signals[] = [
                'source' => 'journal',
                'date' => $date,
                'mood' => $entry->getMood() ?: 'neutral',
                'score' => $this->calculateMoodScore([$entry->getMood() ?: 'neutral']),
            ];
        }

        foreach ($quizResults as $result) {
            if ($result->getCompletedAt() === null) {
                continue;
            }

            $quizMood = $this->mapQuizResultToMood($result);
            $signals[] = [
                'source' => 'quiz',
                'date' => $result->getCompletedAt(),
                'mood' => $quizMood,
                'score' => $this->calculateMoodScore([$quizMood]),
                'reflectionType' => $result->getReflectionLabel()?->getType(),
            ];
        }

        usort($signals, static fn (array $left, array $right) => $left['date'] <=> $right['date']);

        return $signals;
    }

    /**
     * Analyze patterns from past entries and quiz results
     *
     * @param list<Journal> $entries
     * @param list<array{
     *     source:'journal'|'quiz',
     *     date:\DateTimeInterface,
     *     mood:string,
     *     score:float,
     *     reflectionType?:string|null
     * }> $signals
     * @param list<QuizResult> $quizResults
     * @return array<string, mixed>
     */
    private function analyzePatterns(array $entries, array $signals, array $quizResults): array
    {
        $patterns = [
            'byDayOfWeek' => [],
            'byTimeOfDay' => [],
            'moodTrend' => [],
            'triggers' => [],
            'activityMood' => [],
            'quizReflectionTypes' => [],
        ];

        $moodsByDay = [];
        foreach ($signals as $signal) {
            $dayOfWeek = $signal['date']->format('l');
            $mood = $signal['mood'];

            if (!isset($moodsByDay[$dayOfWeek])) {
                $moodsByDay[$dayOfWeek] = [];
            }
            $moodsByDay[$dayOfWeek][] = $mood;
        }

        foreach ($moodsByDay as $day => $moods) {
            $patterns['byDayOfWeek'][$day] = [
                'average' => $this->calculateMoodAverage($moods),
                'common' => $this->getMostCommon($moods),
                'count' => count($moods),
            ];
        }

        $moodsByTime = ['morning' => [], 'afternoon' => [], 'evening' => []];
        foreach ($signals as $signal) {
            $hour = (int) $signal['date']->format('H');
            $timeOfDay = match (true) {
                $hour < 12 => 'morning',
                $hour < 17 => 'afternoon',
                default => 'evening',
            };
            $moodsByTime[$timeOfDay][] = $signal['mood'];
        }

        foreach ($moodsByTime as $time => $moods) {
            if ($moods) {
                $patterns['byTimeOfDay'][$time] = [
                    'average' => $this->calculateMoodAverage($moods),
                    'common' => $this->getMostCommon($moods),
                ];
            }
        }

        $recentCount = min(7, count($signals));
        $earlierCount = min(7, count($signals) - $recentCount);

        if ($earlierCount > 0) {
            $earlierMoods = array_column(array_slice($signals, 0, $earlierCount), 'mood');
            $recentMoods = array_column(array_slice($signals, -$recentCount), 'mood');

            $earlierScore = $this->calculateMoodScore($earlierMoods);
            $recentScore = $this->calculateMoodScore($recentMoods);

            if ($recentScore > $earlierScore) {
                $patterns['moodTrend'] = ['direction' => 'improving', 'change' => $recentScore - $earlierScore];
            } elseif ($recentScore < $earlierScore) {
                $patterns['moodTrend'] = ['direction' => 'declining', 'change' => $earlierScore - $recentScore];
            } else {
                $patterns['moodTrend'] = ['direction' => 'stable', 'change' => 0];
            }
        }

        $patterns['triggers'] = $this->extractTriggers($entries);
        $patterns['activityMood'] = $this->analyzeActivityMoodCorrelation($entries);
        $patterns['quizReflectionTypes'] = $this->summarizeQuizReflections($quizResults);
        $patterns['latestSignal'] = $signals !== [] ? end($signals) : null;

        return $patterns;
    }

    /**
     * Summarize recent quiz reflection labels
     *
     * @param list<QuizResult> $quizResults
     * @return array{common:string, count:int}|array{}
     */
    private function summarizeQuizReflections(array $quizResults): array
    {
        $types = [];

        foreach ($quizResults as $result) {
            $type = $result->getReflectionLabel()?->getType();
            if ($type === null) {
                continue;
            }

            $types[] = $type;
        }

        if ($types === []) {
            return [];
        }

        $counts = array_count_values($types);
        arsort($counts);

        return [
            'common' => (string) array_key_first($counts),
            'count' => count($types),
        ];
    }

    /**
     * Extract triggers from journal content
     *
     * @param list<Journal> $entries
     * @return array{stressful:list<string|null>, happy:list<string|null>, anxious:list<string|null>}
     */
    private function extractTriggers(array $entries): array
    {
        $triggers = [
            'stressful' => [],
            'happy' => [],
            'anxious' => [],
        ];

        $stressKeywords = ['work', 'deadline', 'exam', 'meeting', 'pressure', 'busy', 'overwhelmed', 'tired'];
        $happyKeywords = ['friend', 'family', 'love', 'laugh', 'fun', 'enjoy', 'success', 'achievement'];
        $anxiousKeywords = ['worried', 'anxious', 'afraid', 'nervous', 'uncertain', 'struggling', 'lonely'];

        foreach ($entries as $entry) {
            $content = strtolower((string) $entry->getContent());
            $mood = $entry->getMood() ?? 'neutral';

            foreach ($stressKeywords as $keyword) {
                if (str_contains($content, $keyword)) {
                    $triggers['stressful'][] = $mood;
                }
            }

            foreach ($happyKeywords as $keyword) {
                if (str_contains($content, $keyword)) {
                    $triggers['happy'][] = $mood;
                }
            }

            foreach ($anxiousKeywords as $keyword) {
                if (str_contains($content, $keyword)) {
                    $triggers['anxious'][] = $mood;
                }
            }
        }

        return $triggers;
    }

    /**
     * Analyze activity-mood correlation
     *
     * @param list<Journal> $entries
     * @return array<string, array{common_mood:string, count:int}>
     */
    private function analyzeActivityMoodCorrelation(array $entries): array
    {
        $activities = [
            'work' => [],
            'exercise' => [],
            'social' => [],
            'rest' => [],
        ];

        $activityKeywords = [
            'work' => ['work', 'job', 'office', 'project', 'deadline', 'meeting'],
            'exercise' => ['gym', 'run', 'walk', 'yoga', 'exercise', 'workout', 'sport'],
            'social' => ['friend', 'family', 'party', 'date', 'hang', 'talk'],
            'rest' => ['sleep', 'rest', 'relax', 'movie', 'book', 'chill'],
        ];

        foreach ($entries as $entry) {
            $content = strtolower((string) $entry->getContent());
            $mood = $entry->getMood() ?? 'neutral';

            foreach ($activityKeywords as $activity => $keywords) {
                foreach ($keywords as $keyword) {
                    if (str_contains($content, $keyword)) {
                        $activities[$activity][] = $mood;
                    }
                }
            }
        }

        $result = [];
        foreach ($activities as $activity => $moods) {
            if ($moods) {
                $result[$activity] = [
                    'common_mood' => $this->getMostCommon($moods),
                    'count' => count($moods),
                ];
            }
        }

        return $result;
    }

    /**
     * Generate predictions based on patterns
     *
     * @param array<string, mixed> $patterns
     * @return list<array{
     *     date:string,
     *     dayOfWeek:string,
     *     predictedMood:string,
     *     confidence:int,
     *     reason:list<string>
     * }>
     */
    private function generatePredictions(array $patterns, int $daysAhead): array
    {
        $predictions = [];
        $today = new \DateTimeImmutable();

        for ($i = 1; $i <= $daysAhead; ++$i) {
            $predictDate = $today->modify("+{$i} days");
            $dayOfWeek = $predictDate->format('l');

            $prediction = [
                'date' => $predictDate->format('Y-m-d'),
                'dayOfWeek' => $dayOfWeek,
                'predictedMood' => 'neutral',
                'confidence' => 0,
                'reason' => [],
            ];

            if (isset($patterns['byDayOfWeek'][$dayOfWeek])) {
                $dayPattern = $patterns['byDayOfWeek'][$dayOfWeek];
                if ($dayPattern['count'] >= 2) {
                    $prediction['predictedMood'] = $dayPattern['common'];
                    $prediction['confidence'] += 40;
                    $prediction['reason'][] = "Your journals and quiz history on {$dayOfWeek}s often point to {$dayPattern['common']}";
                }
            }

            if (isset($patterns['moodTrend']['direction'])) {
                if ($patterns['moodTrend']['direction'] === 'improving') {
                    $prediction['confidence'] += 20;
                    $prediction['reason'][] = 'Recent journals and quiz outcomes show improvement';
                } elseif ($patterns['moodTrend']['direction'] === 'declining') {
                    $prediction['confidence'] += 15;
                    $prediction['reason'][] = 'Recent journals and quiz outcomes show more strain than earlier entries';
                }
            }

            if (isset($patterns['quizReflectionTypes']['common'], $patterns['quizReflectionTypes']['count']) && $patterns['quizReflectionTypes']['count'] >= 2) {
                $quizMood = $this->mapReflectionTypeToMood($patterns['quizReflectionTypes']['common']);
                if ($prediction['predictedMood'] === 'neutral' && $quizMood !== 'neutral') {
                    $prediction['predictedMood'] = $quizMood;
                }

                if ($quizMood === $prediction['predictedMood']) {
                    $prediction['confidence'] += 20;
                    $prediction['reason'][] = 'Your recent quiz answers reinforce this emotional pattern';
                }
            }

            if ($prediction['confidence'] === 0 && isset($patterns['latestSignal']['mood'])) {
                $prediction['predictedMood'] = (string) $patterns['latestSignal']['mood'];
                $prediction['confidence'] = 35;
                $prediction['reason'][] = 'Using your most recent journal or quiz signal as a short-term baseline';
            }

            $prediction['confidence'] = min(100, max(0, $prediction['confidence']));

            $predictions[] = $prediction;
        }

        return $predictions;
    }

    /**
     * Calculate average mood score (negative=low, positive=high)
     *
     * @param list<string|null> $moods
     */
    private function calculateMoodScore(array $moods): float
    {
        if (empty($moods)) {
            return 0.0;
        }

        $scores = array_map(fn ($mood) => match ($mood) {
            'sad', 'depressed', 'anxious' => -1,
            'happy', 'excited', 'grateful' => 1,
            default => 0,
        }, $moods);

        return array_sum($scores) / count($scores);
    }

    /**
     * Calculate mood average as numeric value
     *
     * @param list<string|null> $moods
     */
    private function calculateMoodAverage(array $moods): float
    {
        if (empty($moods)) {
            return 0.0;
        }
        return $this->calculateMoodScore($moods);
    }

    /**
     * Get most common mood from list
     *
     * @param list<string|null> $moods
     */
    private function getMostCommon(array $moods): string
    {
        if (empty($moods)) {
            return 'neutral';
        }

        $counts = array_count_values($moods);
        arsort($counts);

        return (string) array_key_first($counts);
    }

    /**
     * Convert a quiz result into a mood-like signal
     */
    private function mapQuizResultToMood(QuizResult $result): string
    {
        $reflectionType = $result->getReflectionLabel()?->getType();
        if ($reflectionType !== null) {
            return $this->mapReflectionTypeToMood($reflectionType);
        }

        $score = $result->getScore() ?? 0;
        $total = max(1, $result->getTotalQuestions() ?? 1);
        $percentage = ($score / $total) * 100;

        return match (true) {
            $percentage >= 80 => 'reflective',
            $percentage >= 60 => 'calm',
            $percentage >= 40 => 'sad',
            default => 'anxious',
        };
    }

    /**
     * Convert reflection labels into mood-like signals
     */
    private function mapReflectionTypeToMood(string $reflectionType): string
    {
        return match ($reflectionType) {
            'high_stress' => 'anxious',
            'seeking_support' => 'sad',
            'balanced' => 'calm',
            'reflective' => 'happy',
            default => 'neutral',
        };
    }

    /**
     * Get insight summary for user
     *
     * @return list<array{type:string, message:string, suggestion:string}>
     */
    public function getPredictionInsights(User $user): array
    {
        $predictions = $this->predictEmotions($user, 7);
        
        if (empty($predictions)) {
            return [];
        }

        $insights = [];
        $highRiskDays = array_filter($predictions, fn ($p) => 
            ($p['predictedMood'] === 'sad' || $p['predictedMood'] === 'anxious') && 
            $p['confidence'] > 50
        );

        if ($highRiskDays) {
            $insights[] = [
                'type' => 'warning',
                'message' => 'Based on your patterns, you may experience challenging emotions on ' . 
                             implode(', ', array_map(fn ($p) => $p['dayOfWeek'], array_slice($highRiskDays, 0, 2))),
                'suggestion' => 'Consider scheduling self-care activities or reaching out to someone you trust'
            ];
        }

        $positivePattern = array_filter($predictions, fn ($p) => 
            ($p['predictedMood'] === 'happy' || $p['predictedMood'] === 'calm') && 
            $p['confidence'] > 60
        );

        if ($positivePattern) {
            $insights[] = [
                'type' => 'positive',
                'message' => 'Great news! Your patterns suggest positive days ahead, especially on ' . $predictions[0]['dayOfWeek'] . 's',
                'suggestion' => 'Plan meaningful activities for these days to maximize your well-being'
            ];
        }

        return $insights;
    }
}
