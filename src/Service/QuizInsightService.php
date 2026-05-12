<?php

namespace App\Service;

use App\Entity\Journal;
use App\Entity\Quiz;
use App\Entity\QuizResult;
use App\Repository\JournalRepository;

class QuizInsightService
{
    public function __construct(private JournalRepository $journalRepository)
    {
    }
    /**
     * @param list<string> $emotions
     * @param iterable<Quiz> $quizzes
     * @return array<int, array{id: int, title: string, category: string, reason: string}>
     */
    public function recommendForMood(string $mood, array $emotions, iterable $quizzes, int $limit = 3): array
    {
        // Map moods to recommended quiz categories based on actual quiz categories
        $categoryMap = match ($mood) {
            'negative' => ['mental', 'habits'],
            'neutral' => ['habits', 'mental'],
            default => ['mental', 'habits'],
        };

        $recommendations = [];

        foreach ($quizzes as $quiz) {
            $id = $quiz->getId();
            if ($id === null) {
                continue;
            }

            $category = strtolower($quiz->getCategory() ?? '');
            $title = strtolower($quiz->getTitle() ?? '');
            $matchedCategory = null;

            // Check if quiz category matches any recommended category
            foreach ($categoryMap as $recommended) {
                if (str_contains($category, strtolower($recommended))) {
                    $matchedCategory = $recommended;
                    break;
                }
            }

            // If no category match, check title for mood-related keywords
            if ($matchedCategory === null) {
                $moodKeywords = [
                    'stress', 'anxiety', 'mental', 'health', 'wellness', 
                    'mindfulness', 'habit', 'calm', 'coping', 'goal'
                ];
                foreach ($moodKeywords as $keyword) {
                    if (str_contains($title, $keyword)) {
                        $matchedCategory = $keyword;
                        break;
                    }
                }
            }

            if ($matchedCategory === null) {
                continue;
            }

            $recommendations[] = [
                'id' => $id,
                'title' => $quiz->getTitle() ?? 'Quiz',
                'category' => $quiz->getCategory() ?? 'General',
                'reason' => sprintf('Recommended for your current mood to explore %s topics.', $matchedCategory),
            ];

            if (count($recommendations) >= $limit) {
                break;
            }
        }

        return $recommendations;
    }

    /**
     * @return array{
     *     totalAttempts: int,
     *     averagePercent: float|null,
     *     recentTrend: string,
     *     scoreBandSummary: string,
     *     therapistSummary: string,
     *     latestAttempts: array<int, array{name: string, percent: float, completedAt: string}>
     * }
     */
    public function summarizeQuizResults(Quiz $quiz): array
    {
        /** @var list<QuizResult> $results */
        $results = array_values($quiz->getResults()->toArray());
        $attempts = count($results);

        if ($attempts === 0) {
            return [
                'totalAttempts' => 0,
                'averagePercent' => null,
                'recentTrend' => 'No participants yet.',
                'scoreBandSummary' => 'No forum activity.',
                'therapistSummary' => 'No one has engaged with this quiz yet. Share it to build community discussion.',
                'latestAttempts' => [],
            ];
        }

        // Count unique participants
        $uniqueParticipants = count(array_unique(array_map(
            fn(QuizResult $r) => $r->getPlayerName() ?: 'Anonymous',
            $results
        )));

        $latestAttempts = [];
        foreach (array_slice($results, 0, 3) as $index => $result) {
            $total = max(1, (int) $result->getTotalQuestions());
            $percent = round(((int) $result->getScore() / $total) * 100, 1);
            $latestAttempts[] = [
                'name' => $result->getPlayerName() ?: 'Anonymous',
                'percent' => $percent,
                'completedAt' => $result->getCompletedAt()?->format('d M Y H:i') ?? 'Recently',
            ];
        }

        // Generate forum-style summary based on related journal entries
        $category = $quiz->getCategory() ?? 'general';
        $therapistSummary = $this->analyzeJournalsByCategory($category);

        $scoreBandSummary = sprintf(
            '%d total quiz completion(s) from %d unique participant(s)',
            $attempts,
            $uniqueParticipants
        );

        return [
            'totalAttempts' => $attempts,
            'averagePercent' => null,
            'recentTrend' => sprintf('%d participants engaged', $uniqueParticipants),
            'scoreBandSummary' => $scoreBandSummary,
            'therapistSummary' => $therapistSummary,
            'latestAttempts' => $latestAttempts,
        ];
    }

    /**
     * Analyze journal entries related to a quiz category and generate a forum-style summary.
     * 
     * @return string Forum-style summary with themes and engagement patterns
     */
    private function analyzeJournalsByCategory(string $category): string
    {
        // Get all journals from the repository
        /** @var list<Journal> $allJournals */
        $allJournals = $this->journalRepository->findAll();
        
        if (empty($allJournals)) {
            return 'No community journal entries yet. Be the first to share your thoughts!';
        }

        // Find journals related to this category
        $relatedJournals = [];
        $categoryKeywords = $this->getCategoryKeywords($category);

        foreach ($allJournals as $journal) {
            if ($this->journalMatchesCategory($journal, $categoryKeywords)) {
                $relatedJournals[] = $journal;
            }
        }

        if (empty($relatedJournals)) {
            return sprintf(
                'No community discussions found for %s yet. Share your thoughts to start the conversation!',
                ucfirst($category)
            );
        }

        // Analyze engagement and themes
        $engagementCount = count($relatedJournals);
        $themes = $this->extractThemesFromJournals($relatedJournals);
        $moodDistribution = $this->analyzeMoodDistribution($relatedJournals);

        // Generate forum summary
        return $this->generateForumSummary($engagementCount, $themes, $moodDistribution, $category);
    }

    /**
     * Get keywords associated with a category for matching journal content.
     * 
     * @return list<string>
     */
    private function getCategoryKeywords(string $category): array
    {
        $categoryKeywords = [
            'stress' => ['stress', 'tense', 'overwhelmed', 'pressure', 'burden', 'overwhelming'],
            'anxiety' => ['anxiety', 'anxious', 'worry', 'worried', 'nervous', 'panic'],
            'calm' => ['calm', 'peaceful', 'serene', 'tranquil', 'relaxed', 'harmony'],
            'coping' => ['cope', 'coping', 'manage', 'strategy', 'resilience', 'endure'],
            'burnout' => ['burnout', 'exhausted', 'fatigue', 'tired', 'drained', 'worn out'],
            'wellness' => ['wellness', 'health', 'healthy', 'exercise', 'yoga', 'meditation', 'wellbeing'],
            'mindfulness' => ['mindfulness', 'mindful', 'present', 'aware', 'consciousness', 'meditation'],
            'reflection' => ['reflect', 'reflection', 'think', 'thought', 'realise', 'realize', 'insight'],
            'balance' => ['balance', 'equilibrium', 'harmony', 'work-life', 'boundaries'],
            'growth' => ['growth', 'develop', 'improve', 'progress', 'evolve', 'transform', 'learn'],
            'confidence' => ['confident', 'confidence', 'belief', 'believe', 'strong', 'capable'],
            'gratitude' => ['grateful', 'gratitude', 'thankful', 'appreciate', 'appreciation', 'bless'],
            'motivation' => ['motivated', 'motivation', 'inspire', 'inspiration', 'driven', 'goal'],
        ];

        $lowerCategory = strtolower($category);
        
        // Check for exact match or partial match
        foreach ($categoryKeywords as $cat => $keywords) {
            if ($cat === $lowerCategory || str_contains($lowerCategory, $cat)) {
                return array_merge($keywords, [$cat, $lowerCategory]);
            }
        }

        // Fallback: if category isn't in our map, use it as a keyword
        return [strtolower($category)];
    }

    /**
     * Check if a journal entry matches category keywords.
     * 
     * @param array<string> $keywords
     */
    private function journalMatchesCategory(Journal $journal, array $keywords): bool
    {
        $content = strtolower(($journal->getTitle() ?? '') . ' ' . ($journal->getContent() ?? ''));
        
        foreach ($keywords as $keyword) {
            if (str_contains($content, strtolower($keyword))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Extract dominant themes from journal entries.
     * 
     * @param array<Journal> $journals
     * @return array<string>
     */
    private function extractThemesFromJournals(array $journals): array
    {
        $themeKeywords = [
            'Personal growth' => ['growth', 'develop', 'improve', 'progress', 'learn', 'change', 'transform'],
            'Relationships' => ['family', 'friend', 'relationship', 'partner', 'love', 'social', 'connect'],
            'Work & Career' => ['work', 'job', 'career', 'boss', 'team', 'project', 'professional'],
            'Mental health' => ['anxiety', 'depression', 'mental', 'therapy', 'counselor', 'psychologist'],
            'Health & fitness' => ['exercise', 'fitness', 'gym', 'run', 'walk', 'health', 'diet', 'sleep'],
            'Spirituality' => ['spiritual', 'faith', 'religion', 'mindful', 'meditation', 'purpose', 'meaning'],
            'Financial' => ['money', 'finance', 'bills', 'debt', 'budget', 'income', 'savings'],
            'Creativity' => ['creative', 'art', 'music', 'write', 'create', 'inspire', 'imagination'],
        ];

        $themeCounts = [];

        foreach ($journals as $journal) {
            $content = strtolower(($journal->getTitle() ?? '') . ' ' . ($journal->getContent() ?? ''));

            foreach ($themeKeywords as $theme => $keywords) {
                foreach ($keywords as $keyword) {
                    if (str_contains($content, $keyword)) {
                        $themeCounts[$theme] = ($themeCounts[$theme] ?? 0) + 1;
                        break; // Count theme once per journal
                    }
                }
            }
        }

        // Sort by frequency and return top themes
        arsort($themeCounts);
        return array_slice(array_keys($themeCounts), 0, 3);
    }

    /**
     * Analyze mood distribution in related journals.
     * 
     * @param array<Journal> $journals
     * @return array<string, int>
     */
    private function analyzeMoodDistribution(array $journals): array
    {
        $moodCounts = [];

        foreach ($journals as $journal) {
            $mood = $journal->getMood() ?? 'unknown';
            $moodCounts[$mood] = ($moodCounts[$mood] ?? 0) + 1;
        }

        arsort($moodCounts);
        return $moodCounts;
    }

    /**
     * Generate a forum-style summary with themes and engagement patterns.
     * 
     * @param array<string, int> $moodDistribution
     * @param array<string> $themes
     */
    private function generateForumSummary(int $engagementCount, array $themes, array $moodDistribution, string $category): string
    {
        $summary = '';

        // Engagement level
        $engagementLevel = match (true) {
            $engagementCount >= 20 => 'vibrant',
            $engagementCount >= 10 => 'active',
            $engagementCount >= 5 => 'growing',
            default => 'emerging',
        };

        $summary .= sprintf(
            '📚 %s discussion with %d journal entries',
            ucfirst($engagementLevel),
            $engagementCount
        );

        // Add dominant themes if available
        if (!empty($themes)) {
            $summary .= sprintf(
                '. Community is exploring: %s',
                implode(', ', $themes)
            );
        }

        // Add mood insight
        if (!empty($moodDistribution)) {
            $dominantMood = array_key_first($moodDistribution);
            $moodCount = $moodDistribution[$dominantMood];
            $moodPercentage = round(($moodCount / $engagementCount) * 100);
            
            $moodEmoji = match ($dominantMood) {
                'positive' => '😊',
                'negative' => '😕',
                'neutral' => '🤔',
                default => '💭',
            };

            $summary .= sprintf(
                '. Overall mood: %s %s (%d%%)',
                $moodEmoji,
                ucfirst($dominantMood),
                $moodPercentage
            );
        }

        return $summary . '.';
    }
}
