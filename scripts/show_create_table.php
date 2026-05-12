<?php


require __DIR__ . '/../vendor/autoload.php';

use App\Kernel;
use Symfony\Component\Dotenv\Dotenv;

if (file_exists(dirname(__DIR__).'/.env')) {
    (new Dotenv())->bootEnv(dirname(__DIR__).'/.env');
}

$kernel = new Kernel($_SERVER['APP_ENV'] ?? 'dev', (bool) ($_SERVER['APP_DEBUG'] ?? true));
$kernel->boot();

$container = $kernel->getContainer();
$doctrine = $container->get('doctrine');
$conn = $doctrine->getConnection();

$sql = "SHOW CREATE TABLE quiz_result";
$stmt = $conn->executeQuery($sql);
$row = $stmt->fetchAssociative();

if ($row) {
    echo $row['Create Table'] ?? json_encode($row, JSON_PRETTY_PRINT);
} else {
    echo "No output for SHOW CREATE TABLE\n";
}
