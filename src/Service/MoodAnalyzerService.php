<?php

namespace App\Service;

class MoodAnalyzerService
{
    public function __construct(
        private SentimentAnalysisService $sentimentAnalysis,
        private AIJournalAnalysisService $aiAnalyzer
    ) {}

    /**
     * @return array{
     *     mood: string,
     *     happiness: float,
     *     emotions: array<int, string>,
     *     positivePercentage: float|int,
     *     negativePercentage: float|int,
     *     positiveCount: int,
     *     negativeCount: int,
     *     report: string,
     *     apiUsed: string,
     *     sentiment: array{sentiment:string, score:float, magnitude:float},
     *     aiAnalysis: array<string, mixed>|null,
     *     triggers: array<int, string>,
     *     insights: string,
     *     recommendation: string,
     *     isUrgent: bool
     * }
     */
    public function analyzeMoodData(string $content, string $title = ''): array
    {
        // Use Claude AI for primary analysis
        $aiResult = $this->aiAnalyzer->analyzeMood($title, $content);
        
        // Keep analysis resilient even when optional sentiment SDKs are unavailable.
        try {
            $sentimentResult = $this->sentimentAnalysis->analyse($content);
            $googleSentiment = [
                'sentiment' => $sentimentResult['sentiment'],
                'score' => $sentimentResult['score'],
                'magnitude' => abs($sentimentResult['score']),
            ];
            $mood = strtolower($sentimentResult['sentiment']);
        } catch (\Throwable) {
            $googleSentiment = [
                'sentiment' => 'Neutral',
                'score' => 0.0,
                'magnitude' => 0.0,
            ];
            $mood = 'neutral';
        }
        $happiness = $this->calculateHappinessScore($googleSentiment);
        
        // Still detect emotions with keywords as secondary analysis
        $emotions = $this->detectEmotions($content);
        
        $aiAnalysis = $aiResult['analysis'];
        $triggers = $aiAnalysis['triggers'] ?? [];
        $insights = $aiAnalysis['insights'] ?? '';
        $recommendation = $aiAnalysis['wellnessRecommendation'] ?? '';
        
        // Generate analysis combining all methods
        $analysis = $this->generateAnalysis([
            'mood' => $mood,
            'happiness' => $happiness,
            'positivePercentage' => max(0, $googleSentiment['score'] * 100),
            'negativePercentage' => max(0, -$googleSentiment['score'] * 100),
            'positiveCount' => 0,
            'negativeCount' => 0,
        ], $emotions, $content, $aiAnalysis);

        return [
            'mood' => $aiAnalysis['primaryMood'] ?? $mood,
            'happiness' => $happiness,
            'emotions' => $emotions,
            'positivePercentage' => max(0, $googleSentiment['score'] * 100),
            'negativePercentage' => max(0, -$googleSentiment['score'] * 100),
            'positiveCount' => 0,
            'negativeCount' => 0,
            'report' => $analysis,
            'apiUsed' => $aiResult['success']
                ? match ($aiResult['provider']) {
                    'gemini' => 'Google Gemini API',
                    'anthropic' => 'Anthropic Claude',
                    'ollama' => 'Local AI (Ollama)',
                    default => 'AI',
                }
                : ($aiResult['provider'] === 'fallback' ? 'Local fallback analysis' : 'Google Cloud NLP'),
            'sentiment' => $googleSentiment,
            'aiAnalysis' => $aiAnalysis,
            'triggers' => $triggers,
            'insights' => $insights,
            'recommendation' => $recommendation,
            'isUrgent' => $aiAnalysis['isUrgent'] ?? false,
        ];
    }

    public function analyzeMood(string $content): string
    {
        return $this->analyzeMoodData($content)['report'];
    }

    /**
     * Get AI-powered journaling prompts based on recent entries
     *
     * @param list<array{title:string, content:string}> $recentEntries
     * @return array<string, mixed>
     */
    public function generateJournalPrompts(array $recentEntries): array
    {
        return $this->aiAnalyzer->generateJournalPrompts($recentEntries);
    }

    /**
     * Analyze emotional trends across multiple entries
     *
     * @param list<array{title:string, content:string}> $entries
     * @return array<string, mixed>
     */
    public function analyzeEmotionalTrends(array $entries): array
    {
        return $this->aiAnalyzer->analyzeEmotionalTrends($entries);
    }

    /**
     * @param array{sentiment:string, score:float, magnitude:float} $sentiment
     */
    private function calculateHappinessScore(array $sentiment): float
    {
        $score = $sentiment['score'];      // -1.0 to 1.0
        $magnitude = $sentiment['magnitude']; // 0.0+

        // Convert score (-1 to 1) to happiness (0 to 10)
        $base = ($score + 1) * 5; // Now 0-10

        // Adjust by magnitude (higher magnitude = stronger emotion)
        if ($score > 0.3) {
            $base += min($magnitude * 1.5, 2); // Max +2
        } elseif ($score < -0.3) {
            $base -= min($magnitude, 3); // Max -3
        }

        return round(max(0, min(10, $base)), 1);
    }

    /**
     * @return array<int, string>
     */
    private function detectEmotions(string $content): array
    {
        $emotionKeywords = [
            'joy' => ['happy', 'joy', 'laugh', 'smile', 'fun', 'excited', 'cheerful'],
            'sadness' => ['sad', 'cry', 'heartbroken', 'miserable', 'depressed', 'down'],
            'anger' => ['angry', 'furious', 'rage', 'mad', 'frustrated', 'irritated'],
            'fear' => ['afraid', 'scared', 'anxious', 'worried', 'terrified', 'nervous'],
            'love' => ['love', 'adore', 'cherish', 'care', 'affection', 'tender'],
            'gratitude' => ['grateful', 'thankful', 'blessed', 'appreciate', 'thanks'],
        ];

        $text = strtolower($content);
        $detectedEmotions = [];

        foreach ($emotionKeywords as $emotion => $keywords) {
            $count = 0;
            foreach ($keywords as $keyword) {
                $count += substr_count($text, $keyword);
            }

            if ($count > 0) {
                $detectedEmotions[] = ucfirst($emotion) . ' (' . $count . ')';
            }
        }

        return $detectedEmotions !== [] ? $detectedEmotions : ['Neutral'];
    }

    /**
     * @param array{
     *     mood: string,
     *     happiness: float,
     *     positivePercentage: float|int,
     *     negativePercentage: float|int,
     *     positiveCount: int,
     *     negativeCount: int
     * } $sentiment
     * @param array<int, string> $emotions
     * @param array<string, mixed>|null $aiAnalysis
     */
    private function generateAnalysis(array $sentiment, array $emotions, string $content, ?array $aiAnalysis = null): string
    {
        // If AI analysis available, use its insights
        if ($aiAnalysis) {
            $report = "AI MOOD ANALYSIS REPORT\n";
            $report .= "=======================\n\n";
            $report .= "Primary Mood: " . $aiAnalysis['primaryMood'] . " (Intensity: " . $aiAnalysis['moodIntensity'] . "/10)\n";
            $report .= "Emotional Tones: " . implode(', ', $aiAnalysis['emotionalTones'] ?? []) . "\n\n";
            
            if (!empty($aiAnalysis['triggers'])) {
                $report .= "Identified Triggers:\n";
                foreach ($aiAnalysis['triggers'] as $trigger) {
                    $report .= "  • " . $trigger . "\n";
                }
                $report .= "\n";
            }
            
            if (!empty($aiAnalysis['patterns'])) {
                $report .= "Recurring Patterns:\n";
                foreach ($aiAnalysis['patterns'] as $pattern) {
                    $report .= "  • " . $pattern . "\n";
                }
                $report .= "\n";
            }
            
            if (!empty($aiAnalysis['positiveFocuses'])) {
                $report .= "Positive Aspects:\n";
                foreach ($aiAnalysis['positiveFocuses'] as $positive) {
                    $report .= "  • " . $positive . "\n";
                }
                $report .= "\n";
            }
            
            $report .= "Analysis: " . $aiAnalysis['insights'] . "\n\n";
            $report .= "Reflection Point: " . $aiAnalysis['suggestedReflection'] . "\n\n";
            $report .= "Recommendation: " . $aiAnalysis['wellnessRecommendation'] . "\n";
            
            if (!empty($aiAnalysis['riskIndicators'])) {
                $report .= "\n⚠️ IMPORTANT NOTES:\n";
                foreach ($aiAnalysis['riskIndicators'] as $indicator) {
                    $report .= "  • " . $indicator . "\n";
                }
            }
            
            if ($aiAnalysis['isUrgent']) {
                $report .= "\n🚨 If you're in crisis, please reach out to a mental health professional or crisis helpline.\n";
            }
            
            return $report;
        }

        // Fallback to original analysis if no AI data
        $mood = $sentiment['mood'];
        $happiness = $sentiment['happiness'];
        $moodLabel = match ($mood) {
            'positive' => 'Positive',
            'negative' => 'Negative',
            default => 'Neutral',
        };

        $emotionsStr = implode(', ', $emotions);
        $insights = [];

        if ($happiness >= 8) {
            $insights[] = "You're in a very positive state of mind. Keep channeling this energy into meaningful activities.";
        } elseif ($happiness >= 6) {
            $insights[] = 'Your overall mood is positive. Try to maintain this momentum and share your positivity with others.';
        } elseif ($happiness <= 2) {
            $insights[] = "It seems you're experiencing difficult emotions. Consider reaching out to someone you trust or practicing self-care.";
        } elseif ($happiness <= 4) {
            $insights[] = 'Your current state seems challenging. Give yourself grace and consider what small steps might help.';
        } else {
            $insights[] = 'Your emotions are balanced. Reflect on what triggered these feelings to build self-awareness.';
        }

        if (stripos($content, 'work') !== false || stripos($content, 'stress') !== false) {
            $insights[] = 'Take regular breaks and practice stress management techniques like deep breathing or meditation.';
        }

        if (stripos($content, 'relationship') !== false) {
            $insights[] = 'Consider having an open conversation to address any relationship concerns.';
        }

        if (strlen($content) > 500) {
            $insights[] = "You've written a detailed entry, and that kind of journaling can support emotional processing.";
        }

        $secondInsight = $insights[1] ?? 'Continue developing self-awareness through journaling.';
        $recommendedAction = match (true) {
            $happiness <= 3 => 'Schedule time for self-care: rest, therapy, or talk to someone.',
            $happiness <= 5 => 'Practice mindfulness: try meditation, take a walk, or journal more.',
            $happiness <= 7 => 'Maintain momentum: continue positive habits and help others.',
            default => 'Share your joy: connect with loved ones and spread positivity.',
        };

        $report = "MOOD ANALYSIS REPORT\n";
        $report .= "=========================================\n\n";
        $report .= "Overall Mood: {$moodLabel}\n";
        $report .= "Happiness Level: {$happiness}/10\n";
        $report .= "Detected Emotions: {$emotionsStr}\n\n";
        $report .= "PSYCHOLOGICAL INSIGHTS\n";
        $report .= "----------------------\n";
        $report .= "- {$insights[0]}\n";
        $report .= "- {$secondInsight}\n\n";
        $report .= "RECOMMENDED ACTION\n";
        $report .= "------------------\n";
        $report .= "-> {$recommendedAction}\n\n";
        $report .= "ANALYSIS NOTES\n";
        $report .= "--------------\n";
        $report .= "Your journal entry contains {$sentiment['positiveCount']} positive word(s) and {$sentiment['negativeCount']} negative word(s), ";
        $report .= "giving insight into your current emotional state. Remember, feelings are temporary and this moment does not define your future.";

        return $report;
    }
}
