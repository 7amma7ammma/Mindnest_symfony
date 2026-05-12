<?php


require __DIR__ . '/../vendor/autoload.php';

use App\Kernel;
use App\Entity\QuizResult;
use Symfony\Component\Dotenv\Dotenv;

if (file_exists(dirname(__DIR__).'/.env')) {
    (new Dotenv())->bootEnv(dirname(__DIR__).'/.env');
}

$kernel = new Kernel($_SERVER['APP_ENV'] ?? 'dev', (bool) ($_SERVER['APP_DEBUG'] ?? true));
$kernel->boot();

$container = $kernel->getContainer();
$em = $container->get('doctrine')->getManager();

$quiz = $em->getRepository(\App\Entity\Quiz::class)->find(2);
if (! $quiz) {
    echo "Quiz id=2 not found\n";
    exit(1);
}

$result = new QuizResult();
$result->setQuiz($quiz);
$result->setPlayerName(null);
$result->setScore(1);
$result->setTotalQuestions(1);
$result->setCompletedAt(new \DateTimeImmutable());

try {
    $em->persist($result);
    $em->flush();
    echo "Inserted QuizResult id=" . $result->getId() . "\n";
} catch (\Throwable $e) {
    echo "Exception: " . get_class($e) . " - " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
}
