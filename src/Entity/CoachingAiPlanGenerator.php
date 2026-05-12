<?php

namespace App\Entity;

use App\Exception\AiPlanGenerationException;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class CoachingAiPlanGenerator
{
    private const DEFAULT_MODEL = 'gpt-4o-mini';

    /**
     * @var array<int, string>
     */
    private const ALLOWED_DIFFICULTIES = ['Easy', 'Medium', 'Hard'];

    /**
     * @var array<string, array{
     *     titlePrefix:string,
     *     description:string,
     *     goals:string,
     *     exercises:array<int, array{
     *         title:string,
     *         description:string,
     *         duration:int,
     *         difficulty:string
     *     }>
     * }>
     */
    private const FALLBACK_LIBRARY = [
        'focus' => [
            'titlePrefix' => 'Focus Reset Plan',
            'description' => 'A structured plan to reduce mental clutter, rebuild concentration, and create shorter but more effective focus routines.',
            'goals' => 'Improve attention span, reduce distraction, and make it easier to begin and finish focused tasks with less overwhelm.',
            'exercises' => [
                [
                    'title' => 'Two-Minute Reset Breath',
                    'description' => 'Sit with both feet on the floor. Inhale for 4 counts, hold for 2, and exhale for 6. Repeat this cycle 6 times. At the end, name the one task you want to focus on next and start it immediately.',
                    'duration' => 4,
                    'difficulty' => 'Easy',
                ],
                [
                    'title' => 'Distraction Dump',
                    'description' => 'Take a sheet of paper and write down every thought, task, or worry competing for your attention. Circle only one item that matters right now. Put the rest aside and commit to that one task for the next work block.',
                    'duration' => 6,
                    'difficulty' => 'Easy',
                ],
                [
                    'title' => 'Single-Task Focus Block',
                    'description' => 'Choose one task. Set a timer for a short work sprint. During the sprint, work only on that task and mark every urge to switch without acting on it. When the timer ends, take one minute to note what helped you stay focused.',
                    'duration' => 10,
                    'difficulty' => 'Medium',
                ],
                [
                    'title' => 'Visual Workspace Reset',
                    'description' => 'Spend two minutes removing extra tabs, notifications, and objects from your workspace. Keep only the tools needed for the current task. Then begin the task with a clear first action, such as opening one file or writing one sentence.',
                    'duration' => 5,
                    'difficulty' => 'Easy',
                ],
                [
                    'title' => 'End-of-Block Reflection',
                    'description' => 'After a focused work block, write three lines: what you finished, what interrupted you, and what you will do first in the next session. This turns focus into a repeatable routine instead of a one-time effort.',
                    'duration' => 5,
                    'difficulty' => 'Easy',
                ],
            ],
        ],
        'anxiety' => [
            'titlePrefix' => 'Calm and Ground Plan',
            'description' => 'A supportive plan designed to lower nervous system activation, build emotional steadiness, and create a calmer response to stressful moments.',
            'goals' => 'Reduce physical tension, create small moments of calm, and build practical coping habits for anxious thoughts and sensations.',
            'exercises' => [
                [
                    'title' => 'Grounding Breath Ladder',
                    'description' => 'Place one hand on your chest and one on your stomach. Breathe in through the nose for 4 counts and out through the mouth for 6 counts. Repeat for several rounds, focusing only on the feeling of the breath leaving your body.',
                    'duration' => 5,
                    'difficulty' => 'Easy',
                ],
                [
                    'title' => '5-4-3-2-1 Grounding',
                    'description' => 'Pause and slowly identify 5 things you can see, 4 you can touch, 3 you can hear, 2 you can smell, and 1 you can taste. Move through each sense one by one until your attention feels more anchored in the present.',
                    'duration' => 6,
                    'difficulty' => 'Easy',
                ],
                [
                    'title' => 'Worry Window',
                    'description' => 'Write down the anxious thought exactly as it appears in your mind. Then answer two questions: what is actually happening right now, and what small action would help me feel safer or more prepared? End by choosing one tiny next step.',
                    'duration' => 8,
                    'difficulty' => 'Medium',
                ],
                [
                    'title' => 'Muscle Release Scan',
                    'description' => 'Starting at your shoulders, tense one muscle group for 5 seconds and release it fully. Move through jaw, hands, stomach, and legs. As you release each area, notice the difference between tension and calm.',
                    'duration' => 7,
                    'difficulty' => 'Medium',
                ],
                [
                    'title' => 'Safe Closing Routine',
                    'description' => 'End the session by naming one thing that helped, one thing you can let go of for today, and one simple action for the next few hours. This helps the body leave the exercise with a sense of direction and closure.',
                    'duration' => 4,
                    'difficulty' => 'Easy',
                ],
            ],
        ],
        'burnout' => [
            'titlePrefix' => 'Energy Recovery Plan',
            'description' => 'A gentle plan focused on reducing overload, restoring mental energy, and creating realistic routines that do not demand too much at once.',
            'goals' => 'Lower exhaustion, reduce pressure, and rebuild consistency through smaller and more sustainable daily actions.',
            'exercises' => [
                [
                    'title' => 'Energy Check-In',
                    'description' => 'Rate your current energy from 1 to 10. Then write one sentence about what is draining you most and one sentence about what would feel supportive today. Use that to choose a task that matches your real capacity instead of pushing past it.',
                    'duration' => 5,
                    'difficulty' => 'Easy',
                ],
                [
                    'title' => 'Tiny Task Method',
                    'description' => 'Pick one task that feels too heavy and break it into the smallest possible first step. Do only that first step for a short timer. When done, pause and decide whether to continue or stop without guilt.',
                    'duration' => 8,
                    'difficulty' => 'Easy',
                ],
                [
                    'title' => 'Pressure Audit',
                    'description' => 'Write down three expectations you feel today. Mark each one as necessary, optional, or unrealistic. Drop or postpone at least one unrealistic expectation before returning to your schedule.',
                    'duration' => 7,
                    'difficulty' => 'Medium',
                ],
                [
                    'title' => 'Micro-Recovery Break',
                    'description' => 'Step away from your main task. Stretch your shoulders, unclench your jaw, drink water, and take slow breaths for one minute. Return only after choosing one clear next action.',
                    'duration' => 4,
                    'difficulty' => 'Easy',
                ],
                [
                    'title' => 'Compassion Debrief',
                    'description' => 'At the end of the day, write down one thing you handled, one sign of fatigue you noticed, and one way you can make tomorrow lighter. The goal is recovery, not self-criticism.',
                    'duration' => 6,
                    'difficulty' => 'Easy',
                ],
            ],
        ],
        'sleep' => [
            'titlePrefix' => 'Sleep Reset Plan',
            'description' => 'A calming plan to quiet mental stimulation at the end of the day and make it easier to transition into rest.',
            'goals' => 'Reduce bedtime tension, create a steadier wind-down routine, and help the mind shift away from overthinking at night.',
            'exercises' => [
                [
                    'title' => 'Screen-to-Rest Transition',
                    'description' => 'Turn off stimulating screens or lower brightness. Spend a few minutes doing one quiet activity such as stretching, reading, or dim-light breathing so your body gets a clear signal that the day is ending.',
                    'duration' => 6,
                    'difficulty' => 'Easy',
                ],
                [
                    'title' => 'Night Thought Download',
                    'description' => 'Write down any unfinished tasks, worries, or reminders that are circling in your head. Then write one sentence that says: these thoughts are stored and do not need to be solved right now.',
                    'duration' => 5,
                    'difficulty' => 'Easy',
                ],
                [
                    'title' => 'Extended Exhale Breathing',
                    'description' => 'Lie down or sit comfortably. Breathe in gently for 4 counts and out for 6 or 7 counts. Continue without forcing the breath. Let your shoulders and jaw relax more on every exhale.',
                    'duration' => 7,
                    'difficulty' => 'Easy',
                ],
                [
                    'title' => 'Body Release Routine',
                    'description' => 'Starting at your forehead and moving downward, relax one part of the body at a time. Silently say “soften” as you release each area. Move slowly through face, shoulders, chest, stomach, and legs.',
                    'duration' => 8,
                    'difficulty' => 'Medium',
                ],
                [
                    'title' => 'Gentle Sleep Cue',
                    'description' => 'Finish with one repeated phrase such as “I can rest without solving everything tonight.” Repeat it slowly while breathing steadily to give your mind a simple anchor as you settle.',
                    'duration' => 4,
                    'difficulty' => 'Easy',
                ],
            ],
        ],
        'confidence' => [
            'titlePrefix' => 'Confidence Building Plan',
            'description' => 'A steady plan to rebuild self-trust, strengthen action over avoidance, and turn small wins into evidence of growth.',
            'goals' => 'Increase self-belief, reduce hesitation, and create a habit of noticing progress through consistent action.',
            'exercises' => [
                [
                    'title' => 'Evidence of Strength',
                    'description' => 'Write down three things you handled well in the last week, even if they felt small. Under each one, note what personal quality helped you do it. This shifts attention from doubt toward real evidence.',
                    'duration' => 6,
                    'difficulty' => 'Easy',
                ],
                [
                    'title' => 'One Brave Action',
                    'description' => 'Choose one action you have been avoiding because it feels intimidating. Make it smaller until it feels possible, then do it immediately. Afterward, write one line about what went better than expected.',
                    'duration' => 8,
                    'difficulty' => 'Medium',
                ],
                [
                    'title' => 'Supportive Self-Talk Rewrite',
                    'description' => 'Write one harsh thought you often have about yourself. Rewrite it as a balanced coaching statement that is honest but encouraging. Read the new version out loud twice.',
                    'duration' => 7,
                    'difficulty' => 'Medium',
                ],
                [
                    'title' => 'Success Snapshot',
                    'description' => 'Picture yourself completing a task with calm confidence. Spend a minute imagining the posture, pace, and attitude of that version of you. Then begin one concrete action while holding that image.',
                    'duration' => 5,
                    'difficulty' => 'Easy',
                ],
                [
                    'title' => 'Daily Win Note',
                    'description' => 'End the day by writing one thing you tried, one thing you learned, and one reason that effort still counts. This builds confidence through repetition rather than perfection.',
                    'duration' => 4,
                    'difficulty' => 'Easy',
                ],
            ],
        ],
    ];

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly ValidatorInterface $validator,
        private readonly ?string $apiKey = null,
        private readonly string $model = self::DEFAULT_MODEL,
    ) {
    }

    /**
     * @return array{
     *     title:string,
     *     description:string,
     *     goals:string,
     *     exercises:array<int, array{title:string, description:string, duration:int, difficulty:string}>,
     *     _meta:array{source:string, model:string}
     * }
     */
    public function generateBlueprint(
        string $goal,
        string $preferredDifficulty,
        int $exerciseCount,
        ?string $extraContext = null
    ): array {
        $goal = $this->cleanText($goal, 500);
        $extraContext = $this->cleanText((string) $extraContext, 500);
        $preferredDifficulty = $this->normalizeDifficulty($preferredDifficulty, true);
        $exerciseCount = max(1, min(8, $exerciseCount));

        if ($goal === '') {
            throw new AiPlanGenerationException('Please describe the goal before generating a plan.');
        }

        if (!$this->hasApiKey()) {
            return $this->buildFallbackBlueprint($goal, $preferredDifficulty, $exerciseCount, $extraContext);
        }

        try {
            $response = $this->httpClient->request('POST', 'https://api.openai.com/v1/responses', [
                'headers' => [
                    'Authorization' => 'Bearer ' . $this->apiKey,
                    'Content-Type' => 'application/json',
                ],
                'json' => [
                    'model' => $this->model !== '' ? $this->model : self::DEFAULT_MODEL,
                    'input' => [
                        [
                            'role' => 'developer',
                            'content' => [
                                [
                                    'type' => 'input_text',
                                    'text' => 'You generate supportive coaching plans for a mental wellness app. Return valid JSON only. Each exercise must include title, description, duration, and difficulty. Duration must be an integer above 1. Difficulty must be Easy, Medium, or Hard.',
                                ],
                            ],
                        ],
                        [
                            'role' => 'user',
                            'content' => [
                                [
                                    'type' => 'input_text',
                                    'text' => $this->buildPrompt($goal, $preferredDifficulty, $exerciseCount, $extraContext),
                                ],
                            ],
                        ],
                    ],
                    'text' => [
                        'format' => [
                            'type' => 'json_schema',
                            'name' => 'coaching_plan_blueprint',
                            'strict' => true,
                            'schema' => $this->getJsonSchema(),
                        ],
                    ],
                    'max_output_tokens' => 1200,
                ],
                'timeout' => 25,
            ]);

            $payload = $response->toArray(false);
            $jsonText = $this->extractJsonText($payload);
            if ($jsonText === '') {
                throw new AiPlanGenerationException('The AI returned an empty response.');
            }

            $decoded = json_decode($jsonText, true, 512, JSON_THROW_ON_ERROR);

            return $this->normalizeBlueprint($decoded, $goal, $preferredDifficulty, $exerciseCount, $extraContext, 'openai');
        } catch (AiPlanGenerationException $exception) {
            throw $exception;
        } catch (\Throwable) {
            return $this->buildFallbackBlueprint($goal, $preferredDifficulty, $exerciseCount, $extraContext);
        }
    }

    /**
     * @param array<string, mixed> $blueprint
     */
    public function buildPlanEntity(array $blueprint, int $ownerId): CoachingPlan
    {
        if ($ownerId < 1) {
            throw new AiPlanGenerationException('The coach user ID must be a positive number.');
        }

        $plan = new CoachingPlan();
        $plan
            ->setUserId($ownerId)
            ->setTitle($this->limitText((string) ($blueprint['title'] ?? 'AI Coaching Plan'), 50))
            ->setDescription($this->cleanText((string) ($blueprint['description'] ?? ''), 3000))
            ->setGoals($this->cleanText((string) ($blueprint['goals'] ?? ''), 3000));

        $exercises = is_array($blueprint['exercises'] ?? null) ? $blueprint['exercises'] : [];
        foreach ($exercises as $exerciseData) {
            if (!is_array($exerciseData)) {
                continue;
            }

            $exercise = new Exercise();
            $exercise
                ->setTitle($this->limitText((string) ($exerciseData['title'] ?? 'AI Exercise'), 100))
                ->setDescription($this->cleanText((string) ($exerciseData['description'] ?? ''), 3000))
                ->setDuration($this->normalizeDuration($exerciseData['duration'] ?? 5))
                ->setDifficultyLevel($this->normalizeDifficulty((string) ($exerciseData['difficulty'] ?? 'Medium')))
                ->setImage(null);

            $plan->addExercise($exercise);
        }

        $errors = [];
        foreach ($this->validator->validate($plan) as $violation) {
            $errors[] = $violation->getMessage();
        }

        foreach ($plan->getExercises() as $exercise) {
            foreach ($this->validator->validate($exercise) as $violation) {
                $errors[] = $violation->getMessage();
            }
        }

        if ($plan->getExercises()->count() === 0) {
            $errors[] = 'The generated plan must contain at least one exercise.';
        }

        if ($errors !== []) {
            throw new AiPlanGenerationException(implode(' ', array_unique($errors)));
        }

        return $plan;
    }

    private function hasApiKey(): bool
    {
        return is_string($this->apiKey) && trim($this->apiKey) !== '';
    }

    private function buildPrompt(string $goal, string $preferredDifficulty, int $exerciseCount, string $extraContext): string
    {
        $lines = [
            'Create a coaching plan for a mental wellness platform.',
            'Goal: ' . $goal,
            'Preferred difficulty: ' . $preferredDifficulty,
            'Number of exercises: ' . $exerciseCount,
        ];

        if ($extraContext !== '') {
            $lines[] = 'Extra context: ' . $extraContext;
        }

        $lines[] = 'Return JSON only with title, description, goals, and exercises.';
        $lines[] = 'Make the plan coherent from start to finish, not generic.';
        $lines[] = 'The plan description should explain the overall strategy of the plan.';
        $lines[] = 'The goals field should describe the intended outcomes for the person.';
        $lines[] = 'Each exercise description must explain how to do the exercise step by step.';
        $lines[] = 'Do not repeat the prompt inside the exercise descriptions.';
        $lines[] = 'Do not use placeholders, markdown, bullet symbols, or generic phrases like "support this goal".';

        return implode("\n", $lines);
    }

    /**
     * @return array<string, mixed>
     */
    private function getJsonSchema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['title', 'description', 'goals', 'exercises'],
            'properties' => [
                'title' => ['type' => 'string'],
                'description' => ['type' => 'string'],
                'goals' => ['type' => 'string'],
                'exercises' => [
                    'type' => 'array',
                    'minItems' => 1,
                    'items' => [
                        'type' => 'object',
                        'additionalProperties' => false,
                        'required' => ['title', 'description', 'duration', 'difficulty'],
                        'properties' => [
                            'title' => ['type' => 'string'],
                            'description' => ['type' => 'string'],
                            'duration' => ['type' => 'integer'],
                            'difficulty' => ['type' => 'string', 'enum' => self::ALLOWED_DIFFICULTIES],
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * @param mixed $payload
     */
    private function extractJsonText(mixed $payload): string
    {
        if (!is_array($payload)) {
            return '';
        }

        $topLevel = trim((string) ($payload['output_text'] ?? ''));
        if ($topLevel !== '') {
            return $topLevel;
        }

        $output = $payload['output'] ?? null;
        if (!is_array($output)) {
            return '';
        }

        $chunks = [];
        foreach ($output as $message) {
            if (!is_array($message)) {
                continue;
            }

            $content = $message['content'] ?? null;
            if (!is_array($content)) {
                continue;
            }

            foreach ($content as $item) {
                if (!is_array($item)) {
                    continue;
                }

                $text = trim((string) ($item['text'] ?? ''));
                if ($text !== '') {
                    $chunks[] = $text;
                }
            }
        }

        return trim(implode("\n", $chunks));
    }

    /**
     * @param mixed $decoded
     * @return array{
     *     title:string,
     *     description:string,
     *     goals:string,
     *     exercises:array<int, array{title:string, description:string, duration:int, difficulty:string}>,
     *     _meta:array{source:string, model:string}
     * }
     */
    private function normalizeBlueprint(
        mixed $decoded,
        string $goal,
        string $preferredDifficulty,
        int $exerciseCount,
        string $extraContext,
        string $source
    ): array {
        $data = is_array($decoded) ? $decoded : [];
        $exercises = [];

        if (is_array($data['exercises'] ?? null)) {
            foreach ($data['exercises'] as $index => $exerciseData) {
                if (!is_array($exerciseData)) {
                    continue;
                }

                $exercises[] = [
                    'title' => $this->limitText((string) ($exerciseData['title'] ?? ('Exercise ' . ((int) $index + 1))), 100),
                    'description' => $this->cleanText((string) ($exerciseData['description'] ?? 'A practical coaching exercise.'), 3000),
                    'duration' => $this->normalizeDuration($exerciseData['duration'] ?? 5),
                    'difficulty' => $this->normalizeDifficulty((string) ($exerciseData['difficulty'] ?? $preferredDifficulty)),
                ];
            }
        }

        while (count($exercises) < $exerciseCount) {
            $theme = $this->detectTheme($goal . ' ' . $extraContext);
            $exercises[] = $this->buildFallbackExercise($theme, count($exercises), $goal, $preferredDifficulty, $extraContext);
        }

        $exercises = array_slice($exercises, 0, $exerciseCount);

        return [
            'title' => $this->limitText((string) ($data['title'] ?? $this->buildFallbackTitle('Support Plan', $goal)), 50),
            'description' => $this->cleanText((string) ($data['description'] ?? $this->buildFallbackDescription('A supportive plan designed to help you make steady progress with practical exercises.', $goal, $extraContext)), 3000),
            'goals' => $this->cleanText((string) ($data['goals'] ?? $this->buildFallbackGoals('Build steadier coping skills, improve self-regulation, and create a realistic routine you can continue over time.', $goal, $extraContext)), 3000),
            'exercises' => $exercises,
            '_meta' => [
                'source' => $source,
                'model' => $this->model !== '' ? $this->model : self::DEFAULT_MODEL,
            ],
        ];
    }

    /**
     * @return array{
     *     title:string,
     *     description:string,
     *     goals:string,
     *     exercises:array<int, array{title:string, description:string, duration:int, difficulty:string}>,
     *     _meta:array{source:string, model:string}
     * }
     */
    private function buildFallbackBlueprint(
        string $goal,
        string $preferredDifficulty,
        int $exerciseCount,
        string $extraContext
    ): array {
        $theme = $this->detectTheme($goal . ' ' . $extraContext);
        $template = self::FALLBACK_LIBRARY[$theme] ?? self::FALLBACK_LIBRARY['focus'];
        $exercises = [];

        for ($index = 0; $index < $exerciseCount; $index++) {
            $exercises[] = $this->buildFallbackExercise($theme, $index, $goal, $preferredDifficulty, $extraContext);
        }

        return [
            'title' => $this->buildFallbackTitle($template['titlePrefix'], $goal),
            'description' => $this->buildFallbackDescription($template['description'], $goal, $extraContext),
            'goals' => $this->buildFallbackGoals($template['goals'], $goal, $extraContext),
            'exercises' => $exercises,
            '_meta' => [
                'source' => 'fallback',
                'model' => $this->model !== '' ? $this->model : self::DEFAULT_MODEL,
            ],
        ];
    }

    /**
     * @return array{title:string, description:string, duration:int, difficulty:string}
     */
    private function buildFallbackExercise(string $theme, int $index, string $goal, string $preferredDifficulty, string $extraContext): array
    {
        $template = self::FALLBACK_LIBRARY[$theme] ?? self::FALLBACK_LIBRARY['focus'];
        $exerciseTemplates = $template['exercises'];
        $exerciseTemplate = $exerciseTemplates[$index % count($exerciseTemplates)];
        $difficulty = $preferredDifficulty === 'Any'
            ? $exerciseTemplate['difficulty']
            : $this->normalizeDifficulty($preferredDifficulty);

        return [
            'title' => $this->limitText($exerciseTemplate['title'], 100),
            'description' => $this->cleanText($exerciseTemplate['description'], 3000),
            'duration' => $this->normalizeDuration($exerciseTemplate['duration']),
            'difficulty' => $difficulty,
        ];
    }

    private function buildFallbackTitle(string $titlePrefix, string $goal): string
    {
        return $this->limitText($titlePrefix, 50);
    }

    private function buildFallbackDescription(string $baseDescription, string $goal, string $extraContext): string
    {
        $description = $baseDescription;

        $goalSummary = $this->summarizeGoal($goal);
        if ($goalSummary !== '') {
            $description .= ' It is designed to help the person feel more steady, more capable, and more supported while working through ' . $goalSummary . '.';
        }

        if ($extraContext !== '') {
            $description .= ' The rhythm of the plan stays gentle and realistic so progress can build without adding more pressure.';
        }

        return $this->cleanText($description, 3000);
    }

    private function buildFallbackGoals(string $baseGoals, string $goal, string $extraContext): string
    {
        $goals = $baseGoals;

        $goalSummary = $this->summarizeGoal($goal);
        if ($goalSummary !== '') {
            $goals .= ' The plan also focuses on helping the person regain a clearer sense of direction, rebuild trust in small daily actions, and reduce the feeling of being overwhelmed by everything at once while moving through ' . $goalSummary . '.';
        } else {
            $goals .= ' The plan also focuses on helping the person regain a clearer sense of direction, rebuild trust in small daily actions, and reduce the feeling of being overwhelmed by everything at once.';
        }

        if ($extraContext !== '') {
            $goals .= ' It aims to create momentum through manageable routines, calmer decision-making, and exercises that are easier to return to consistently even during difficult days.';
        }

        return $this->cleanText($goals, 3000);
    }

    private function summarizeGoal(string $goal): string
    {
        $goal = $this->cleanText($goal, 180);
        if ($goal === '') {
            return '';
        }

        $lower = mb_strtolower($goal);

        return match (true) {
            str_contains($lower, 'anxiety'),
            str_contains($lower, 'panic'),
            str_contains($lower, 'stress'),
            str_contains($lower, 'overthinking') => 'high anxiety and emotional overload',

            str_contains($lower, 'focus'),
            str_contains($lower, 'concentrat'),
            str_contains($lower, 'attention') => 'focus and concentration difficulties',

            str_contains($lower, 'burnout'),
            str_contains($lower, 'exhaust'),
            str_contains($lower, 'drained'),
            str_contains($lower, 'fatigue') => 'mental exhaustion and low energy',

            str_contains($lower, 'sleep'),
            str_contains($lower, 'insomnia'),
            str_contains($lower, 'rest') => 'restlessness and sleep disruption',

            str_contains($lower, 'confidence'),
            str_contains($lower, 'self-esteem'),
            str_contains($lower, 'self doubt') => 'low confidence and hesitation',

            default => 'the current pressure they are dealing with',
        };
    }

    private function detectTheme(string $text): string
    {
        $text = mb_strtolower($text);

        return match (true) {
            str_contains($text, 'anxiety'),
            str_contains($text, 'panic'),
            str_contains($text, 'stress'),
            str_contains($text, 'overthinking') => 'anxiety',

            str_contains($text, 'focus'),
            str_contains($text, 'concentrat'),
            str_contains($text, 'attention'),
            str_contains($text, 'study'),
            str_contains($text, 'productiv') => 'focus',

            str_contains($text, 'burnout'),
            str_contains($text, 'exhaust'),
            str_contains($text, 'drained'),
            str_contains($text, 'tired'),
            str_contains($text, 'fatigue') => 'burnout',

            str_contains($text, 'sleep'),
            str_contains($text, 'insomnia'),
            str_contains($text, 'night'),
            str_contains($text, 'rest') => 'sleep',

            str_contains($text, 'confidence'),
            str_contains($text, 'self-esteem'),
            str_contains($text, 'self doubt'),
            str_contains($text, 'setback') => 'confidence',

            default => 'focus',
        };
    }

    private function cleanText(string $text, int $limit): string
    {
        $text = strip_tags($text);
        $text = preg_replace('/\s+/', ' ', $text) ?? '';
        $text = trim($text);

        return $this->limitText($text, $limit);
    }

    private function limitText(string $text, int $limit): string
    {
        return mb_substr(trim($text), 0, $limit);
    }

    private function normalizeDuration(mixed $duration): int
    {
        $duration = (int) $duration;

        return $duration > 1 ? $duration : 5;
    }

    private function normalizeDifficulty(string $difficulty, bool $allowAny = false): string
    {
        $difficulty = ucfirst(mb_strtolower(trim($difficulty)));

        if ($allowAny && $difficulty === 'Any') {
            return 'Any';
        }

        if (in_array($difficulty, self::ALLOWED_DIFFICULTIES, true)) {
            return $difficulty;
        }

        return 'Medium';
    }
}
