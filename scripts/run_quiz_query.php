<?php
require __DIR__ . '/../vendor/autoload.php';

// Load .env if present so DATABASE_URL and other vars are available
if (file_exists(dirname(__DIR__) . '/.env')) {
    (new Symfony\Component\Dotenv\Dotenv())->loadEnv(dirname(__DIR__) . '/.env');
}

require __DIR__ . '/../src/Kernel.php';

use App\Entity\Quiz;

$kernel = new App\Kernel($_SERVER['APP_ENV'] ?? 'dev', (bool) ($_SERVER['APP_DEBUG'] ?? true));
$kernel->boot();
$container = $kernel->getContainer();
/** @var \Doctrine\ORM\EntityManagerInterface $em */
$em = $container->get('doctrine')->getManager();
$repo = $em->getRepository(Quiz::class);

try {
    $results = $repo->findForIndex(null, 'newest');
    echo "Query succeeded, got " . count($results) . " results\n";
} catch (\Exception $e) {
    echo "Exception: " . get_class($e) . " - " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
}

$kernel->shutdown();
