<?php

namespace App\Tests\Service;

use App\Entity\Book;
use App\Entity\Quiz;
use App\Entity\QuizResult;
use App\Entity\ReflectionLabel;
use App\Entity\QuizBook;
use App\Repository\BookRepository;
use App\Repository\QuizBookRepository;
use App\Service\BookRecommendationService;
use App\Service\BookService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;

class BookRecommendationServiceTest extends TestCase
{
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

    private function createQuizWithId(?int $id): Quiz
    {
        $quiz = new Quiz();
        $this->setPrivateProperty($quiz, 'id', $id);

        return $quiz;
    }

    private function createReflectionLabel(string $type): ReflectionLabel
    {
        try {
            return new ReflectionLabel($type);
        } catch (\Throwable) {
            $label = new ReflectionLabel();
            $this->setPrivateProperty($label, 'type', $type);

            return $label;
        }
    }

    private function createQuizResultWithReflectionLabel(?ReflectionLabel $label): QuizResult
    {
        $quizResult = new QuizResult();

        if (method_exists($quizResult, 'setReflectionLabel')) {
            $quizResult->setReflectionLabel($label);
        } else {
            $this->setPrivateProperty($quizResult, 'reflectionLabel', $label);
        }

        return $quizResult;
    }

    private function createQuizResultWithScore(int $score, int $totalQuestions): QuizResult
    {
        $quizResult = new QuizResult();

        if (method_exists($quizResult, 'setScore')) {
            $quizResult->setScore($score);
        } else {
            $this->setPrivateProperty($quizResult, 'score', $score);
        }

        if (method_exists($quizResult, 'setTotalQuestions')) {
            $quizResult->setTotalQuestions($totalQuestions);
        } else {
            $this->setPrivateProperty($quizResult, 'totalQuestions', $totalQuestions);
        }

        return $quizResult;
    }

    private function createService(
        BookService $bookService,
        BookRepository $bookRepository,
        QuizBookRepository $quizBookRepository,
        EntityManagerInterface $em
    ): BookRecommendationService {
        return new BookRecommendationService(
            $bookService,
            $bookRepository,
            $quizBookRepository,
            $em
        );
    }

    public function testGenerateRecommendationsReturnsEmptyArrayWhenNoReflectionLabel(): void
    {
        $bookService = $this->createMock(BookService::class);
        $bookRepository = $this->createMock(BookRepository::class);
        $quizBookRepository = $this->createMock(QuizBookRepository::class);
        $em = $this->createMock(EntityManagerInterface::class);

        $bookService
            ->expects($this->never())
            ->method('getBooksByCategory');

        $em
            ->expects($this->never())
            ->method('persist');

        $em
            ->expects($this->never())
            ->method('flush');

        $service = $this->createService($bookService, $bookRepository, $quizBookRepository, $em);

        $quizResult = $this->createQuizResultWithReflectionLabel(null);
        $quiz = $this->createQuizWithId(1);

        $result = $service->generateRecommendations($quizResult, $quiz);

        $this->assertSame([], $result);
    }

    public function testGenerateRecommendationsCreatesBooksAndQuizBookLinks(): void
    {
        $reflectionLabel = $this->createReflectionLabel(ReflectionLabel::HIGH_STRESS);
        $quizResult = $this->createQuizResultWithReflectionLabel($reflectionLabel);
        $quiz = $this->createQuizWithId(10);

        $bookOne = new Book();
        $bookTwo = new Book();

        $googleBooks = [
            [
                'title' => 'Stress Relief Book',
                'description' => 'A practical guide for stress relief.',
            ],
            [
                'title' => 'Mindfulness Book',
                'description' => 'A mindfulness guide.',
            ],
        ];

        $bookService = $this->createMock(BookService::class);
        $bookRepository = $this->createMock(BookRepository::class);
        $quizBookRepository = $this->createMock(QuizBookRepository::class);
        $em = $this->createMock(EntityManagerInterface::class);

        $bookService
            ->expects($this->once())
            ->method('getBooksByCategory')
            ->with($this->equalTo('stress management anxiety relief mindfulness'))
            ->willReturn($googleBooks);

        $bookRepository
            ->expects($this->exactly(2))
            ->method('findOrCreateFromGoogleBooks')
            ->willReturnOnConsecutiveCalls($bookOne, $bookTwo);

        $em
            ->expects($this->exactly(2))
            ->method('persist')
            ->with($this->isInstanceOf(QuizBook::class));

        $em
            ->expects($this->once())
            ->method('flush');

        $service = $this->createService($bookService, $bookRepository, $quizBookRepository, $em);

        $result = $service->generateRecommendations($quizResult, $quiz, 2);

        $this->assertCount(2, $result);
        $this->assertSame($bookOne, $result[0]);
        $this->assertSame($bookTwo, $result[1]);
    }

    public function testGenerateRecommendationsRespectsLimit(): void
    {
        $reflectionLabel = $this->createReflectionLabel(ReflectionLabel::BALANCED);
        $quizResult = $this->createQuizResultWithReflectionLabel($reflectionLabel);
        $quiz = $this->createQuizWithId(10);

        $book = new Book();

        $googleBooks = [
            ['title' => 'Book 1', 'description' => 'Description 1'],
            ['title' => 'Book 2', 'description' => 'Description 2'],
            ['title' => 'Book 3', 'description' => 'Description 3'],
        ];

        $bookService = $this->createMock(BookService::class);
        $bookRepository = $this->createMock(BookRepository::class);
        $quizBookRepository = $this->createMock(QuizBookRepository::class);
        $em = $this->createMock(EntityManagerInterface::class);

        $bookService
            ->expects($this->once())
            ->method('getBooksByCategory')
            ->with($this->equalTo('wellness balance self-care positive psychology'))
            ->willReturn($googleBooks);

        $bookRepository
            ->expects($this->once())
            ->method('findOrCreateFromGoogleBooks')
            ->willReturn($book);

        $em
            ->expects($this->once())
            ->method('persist');

        $em
            ->expects($this->once())
            ->method('flush');

        $service = $this->createService($bookService, $bookRepository, $quizBookRepository, $em);

        $result = $service->generateRecommendations($quizResult, $quiz, 1);

        $this->assertCount(1, $result);
        $this->assertSame($book, $result[0]);
    }

    public function testGenerateRecommendationsSkipsFailedBookCreation(): void
    {
        $reflectionLabel = $this->createReflectionLabel(ReflectionLabel::REFLECTIVE);
        $quizResult = $this->createQuizResultWithReflectionLabel($reflectionLabel);
        $quiz = $this->createQuizWithId(10);

        $book = new Book();

        $googleBooks = [
            ['title' => 'Broken Book', 'description' => 'Broken description'],
            ['title' => 'Valid Book', 'description' => 'Valid description'],
        ];

        $bookService = $this->createMock(BookService::class);
        $bookRepository = $this->createMock(BookRepository::class);
        $quizBookRepository = $this->createMock(QuizBookRepository::class);
        $em = $this->createMock(EntityManagerInterface::class);

        $bookService
            ->expects($this->once())
            ->method('getBooksByCategory')
            ->with($this->equalTo('personal growth self-awareness mindfulness reflection'))
            ->willReturn($googleBooks);

        $bookRepository
            ->expects($this->exactly(2))
            ->method('findOrCreateFromGoogleBooks')
            ->willReturnCallback(function (array $bookData) use ($book): Book {
                if ($bookData['title'] === 'Broken Book') {
                    throw new \RuntimeException('Book creation failed.');
                }

                return $book;
            });

        $em
            ->expects($this->once())
            ->method('persist');

        $em
            ->expects($this->once())
            ->method('flush');

        $service = $this->createService($bookService, $bookRepository, $quizBookRepository, $em);

        $result = $service->generateRecommendations($quizResult, $quiz, 2);

        $this->assertCount(1, $result);
        $this->assertSame($book, $result[0]);
    }

   public function testGetQuizBooksReturnsEmptyArrayWhenQuizHasNoId(): void
{
    $bookService = $this->createMock(BookService::class);
    $bookRepository = $this->createMock(BookRepository::class);
    $quizBookRepository = $this->createMock(QuizBookRepository::class);
    $em = $this->createMock(EntityManagerInterface::class);

    $quizBookRepository
        ->expects($this->never())
        ->method('findByQuiz');

    $service = $this->createService($bookService, $bookRepository, $quizBookRepository, $em);

    $quiz = $this->createMock(Quiz::class);
    $quiz
        ->method('getId')
        ->willReturn(null);

    $result = $service->getQuizBooks($quiz);

    $this->assertSame([], $result);
}
    public function testGetQuizBooksReturnsRepositoryResultsWhenQuizHasId(): void
    {
        $bookService = $this->createMock(BookService::class);
        $bookRepository = $this->createMock(BookRepository::class);
        $quizBookRepository = $this->createMock(QuizBookRepository::class);
        $em = $this->createMock(EntityManagerInterface::class);

        $quiz = $this->createQuizWithId(55);
        $quizBooks = [
            new QuizBook(),
            new QuizBook(),
        ];

        $quizBookRepository
            ->expects($this->once())
            ->method('findByQuiz')
            ->with(55)
            ->willReturn($quizBooks);

        $service = $this->createService($bookService, $bookRepository, $quizBookRepository, $em);

        $result = $service->getQuizBooks($quiz);

        $this->assertSame($quizBooks, $result);
    }

    public function testDetermineReflectionLabelReturnsExistingReflectiveLabelForHighScore(): void
    {
        $existingLabel = $this->createReflectionLabel(ReflectionLabel::REFLECTIVE);
        $quizResult = $this->createQuizResultWithScore(8, 10);

        $bookService = $this->createMock(BookService::class);
        $bookRepository = $this->createMock(BookRepository::class);
        $quizBookRepository = $this->createMock(QuizBookRepository::class);
        $em = $this->createMock(EntityManagerInterface::class);
        $labelRepository = $this->createMock(EntityRepository::class);

        $labelRepository
            ->expects($this->once())
            ->method('findOneBy')
            ->with(['type' => ReflectionLabel::REFLECTIVE])
            ->willReturn($existingLabel);

        $em
            ->expects($this->once())
            ->method('getRepository')
            ->with(ReflectionLabel::class)
            ->willReturn($labelRepository);

        $em
            ->expects($this->never())
            ->method('persist');

        $em
            ->expects($this->never())
            ->method('flush');

        $service = $this->createService($bookService, $bookRepository, $quizBookRepository, $em);

        $result = $service->determineReflectionLabel($quizResult);

        $this->assertSame($existingLabel, $result);
    }

    public function testDetermineReflectionLabelCreatesLabelWhenMissing(): void
    {
        $quizResult = $this->createQuizResultWithScore(3, 10);

        $bookService = $this->createMock(BookService::class);
        $bookRepository = $this->createMock(BookRepository::class);
        $quizBookRepository = $this->createMock(QuizBookRepository::class);
        $em = $this->createMock(EntityManagerInterface::class);
        $labelRepository = $this->createMock(EntityRepository::class);

        $labelRepository
            ->expects($this->once())
            ->method('findOneBy')
            ->with(['type' => ReflectionLabel::HIGH_STRESS])
            ->willReturn(null);

        $em
            ->expects($this->once())
            ->method('getRepository')
            ->with(ReflectionLabel::class)
            ->willReturn($labelRepository);

        $em
            ->expects($this->once())
            ->method('persist')
            ->with($this->isInstanceOf(ReflectionLabel::class));

        $em
            ->expects($this->once())
            ->method('flush');

        $service = $this->createService($bookService, $bookRepository, $quizBookRepository, $em);

        $result = $service->determineReflectionLabel($quizResult);

        $this->assertInstanceOf(ReflectionLabel::class, $result);
        $this->assertSame(ReflectionLabel::HIGH_STRESS, $result->getType());
    }
}