<?php

namespace App\Service;

use App\Entity\Quiz;
use App\Entity\QuizResult;
use App\Entity\ReflectionLabel;
use App\Entity\QuizBook;
use App\Repository\BookRepository;
use App\Repository\QuizBookRepository;
use Doctrine\ORM\EntityManagerInterface;

class BookRecommendationService
{
    private const REFLECTION_QUERIES = [
        'high_stress' => 'stress management anxiety relief mindfulness',
        'balanced' => 'wellness balance self-care positive psychology',
        'seeking_support' => 'depression support mental health therapy',
        'reflective' => 'personal growth self-awareness mindfulness reflection',
    ];

    public function __construct(
        private BookService $bookService,
        private BookRepository $bookRepository,
        private QuizBookRepository $quizBookRepository,
        private EntityManagerInterface $em,
    ) {}

    /**
     * Generate book recommendations based on quiz result reflection label
     *
     * @return list<\App\Entity\Book>
     */
    public function generateRecommendations(QuizResult $quizResult, Quiz $quiz, int $limit = 3): array
    {
        $reflectionLabel = $quizResult->getReflectionLabel();
        
        if (!$reflectionLabel) {
            return [];
        }

        $query = self::REFLECTION_QUERIES[$reflectionLabel->getType()] ?? 'self-help wellness';
        $googleBooks = $this->bookService->getBooksByCategory($query);
        
        $recommended = [];
        $count = 0;

        foreach ($googleBooks as $bookData) {
            if ($count >= $limit) {
                break;
            }

            try {
                $book = $this->bookRepository->findOrCreateFromGoogleBooks($bookData);
                
                // Create quiz book link
                $quizBook = new QuizBook();
                $quizBook->setQuiz($quiz);
                $quizBook->setBook($book);
                $quizBook->setRecommendationNotes(
                    sprintf(
                        'Recommended for %s - %s',
                        ReflectionLabel::LABELS[$reflectionLabel->getType()] ?? $reflectionLabel->getType(),
                        $bookData['description']
                    )
                );
                
                $this->em->persist($quizBook);
                $recommended[] = $book;
                $count++;
            } catch (\Exception $e) {
                error_log('Failed to create book recommendation: ' . $e->getMessage());
                continue;
            }
        }

        $this->em->flush();
        return $recommended;
    }

    /**
     * Get existing recommendations for a quiz
     *
     * @return list<QuizBook>
     */
    public function getQuizBooks(Quiz $quiz): array
    {
        $quizId = $quiz->getId();

        return $quizId !== null ? $this->quizBookRepository->findByQuiz($quizId) : [];
    }

    /**
     * Determine reflection label based on quiz answers (could use ML/sentiment analysis)
     */
    public function determineReflectionLabel(QuizResult $quizResult): ReflectionLabel
    {
        $score = $quizResult->getScore() ?? 0;
        $total = $quizResult->getTotalQuestions() ?? 1;
        $percentage = ($score / $total) * 100;

        // Simple logic: could be replaced with ML model
        if ($percentage >= 80) {
            $type = ReflectionLabel::REFLECTIVE;
        } elseif ($percentage >= 60) {
            $type = ReflectionLabel::BALANCED;
        } elseif ($percentage >= 40) {
            $type = ReflectionLabel::SEEKING_SUPPORT;
        } else {
            $type = ReflectionLabel::HIGH_STRESS;
        }

        $label = $this->em->getRepository(ReflectionLabel::class)->findOneBy(['type' => $type]);
        
        if (!$label) {
            $label = new ReflectionLabel($type);
            $this->em->persist($label);
            $this->em->flush();
        }

        return $label;
    }
}
