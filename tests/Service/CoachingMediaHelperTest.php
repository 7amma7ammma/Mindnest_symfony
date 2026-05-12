<?php

namespace App\Tests\Service;

use App\Service\CoachingMediaHelper;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\KernelInterface;

class CoachingMediaHelperTest extends TestCase
{
    private string $projectDir;

    protected function setUp(): void
    {
        $this->projectDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'mindnest_media_test_' . uniqid();

        mkdir($this->projectDir, 0777, true);
        mkdir($this->projectDir . '/public/uploads/plans', 0777, true);
        mkdir($this->projectDir . '/public/uploads/exercises', 0777, true);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->projectDir);
    }

    private function createService(): CoachingMediaHelper
    {
        $kernel = $this->createMock(KernelInterface::class);

        $kernel
            ->method('getProjectDir')
            ->willReturn($this->projectDir);

        return new CoachingMediaHelper($kernel);
    }

    private function removeDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        $items = scandir($directory);

        if ($items === false) {
            return;
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $path = $directory . DIRECTORY_SEPARATOR . $item;

            if (is_dir($path)) {
                $this->removeDirectory($path);
            } else {
                @unlink($path);
            }
        }

        @rmdir($directory);
    }

    public function testResolvePlanFilenameReturnsNullWhenPathIsNull(): void
    {
        $service = $this->createService();

        $result = $service->resolvePlanFilename(null);

        $this->assertNull($result);
    }

    public function testResolveExerciseFilenameReturnsNullWhenPathIsEmpty(): void
    {
        $service = $this->createService();

        $result = $service->resolveExerciseFilename('   ');

        $this->assertNull($result);
    }

    public function testResolvePlanFilenameReturnsExistingFilename(): void
    {
        $service = $this->createService();

        $targetFile = $this->projectDir . '/public/uploads/plans/plan-image.jpg';
        file_put_contents($targetFile, 'fake image content');

        $result = $service->resolvePlanFilename('plan-image.jpg');

        $this->assertSame('plan-image.jpg', $result);
    }

    public function testResolveExerciseFilenameReturnsExistingFilename(): void
    {
        $service = $this->createService();

        $targetFile = $this->projectDir . '/public/uploads/exercises/exercise-video.mp4';
        file_put_contents($targetFile, 'fake video content');

        $result = $service->resolveExerciseFilename('exercise-video.mp4');

        $this->assertSame('exercise-video.mp4', $result);
    }

    public function testResolveFilenameExtractsBasenameFromStoredPath(): void
    {
        $service = $this->createService();

        $targetFile = $this->projectDir . '/public/uploads/plans/image.png';
        file_put_contents($targetFile, 'fake image content');

        $result = $service->resolvePlanFilename('old/folder/path/image.png');

        $this->assertSame('image.png', $result);
    }

    public function testResolveFilenameHandlesWindowsStylePath(): void
    {
        $service = $this->createService();

        $targetFile = $this->projectDir . '/public/uploads/exercises/media.png';
        file_put_contents($targetFile, 'fake image content');

        $result = $service->resolveExerciseFilename('C:\\old\\folder\\media.png');

        $this->assertSame('media.png', $result);
    }

    public function testResolvePlanFilenameCopiesAbsoluteFileIntoUploadsFolder(): void
    {
        $service = $this->createService();

        $sourceFile = $this->projectDir . '/source-plan.jpg';
        file_put_contents($sourceFile, 'source plan content');

        $result = $service->resolvePlanFilename($sourceFile);

        $this->assertSame('source-plan.jpg', $result);
        $this->assertFileExists($this->projectDir . '/public/uploads/plans/source-plan.jpg');
        $this->assertSame(
            'source plan content',
            file_get_contents($this->projectDir . '/public/uploads/plans/source-plan.jpg')
        );
    }

    public function testResolveExerciseFilenameCopiesAbsoluteFileIntoUploadsFolder(): void
    {
        $service = $this->createService();

        $sourceFile = $this->projectDir . '/source-exercise.jpg';
        file_put_contents($sourceFile, 'source exercise content');

        $result = $service->resolveExerciseFilename($sourceFile);

        $this->assertSame('source-exercise.jpg', $result);
        $this->assertFileExists($this->projectDir . '/public/uploads/exercises/source-exercise.jpg');
        $this->assertSame(
            'source exercise content',
            file_get_contents($this->projectDir . '/public/uploads/exercises/source-exercise.jpg')
        );
    }

    public function testResolvePlanFilenameReturnsNullWhenFileDoesNotExist(): void
    {
        $service = $this->createService();

        $result = $service->resolvePlanFilename('missing-image.jpg');

        $this->assertNull($result);
    }

    public function testResolveExerciseFilenameCreatesUploadDirectoryWhenCopyingAbsoluteFile(): void
    {
        $this->removeDirectory($this->projectDir . '/public/uploads/exercises');

        $service = $this->createService();

        $sourceFile = $this->projectDir . '/absolute-exercise.png';
        file_put_contents($sourceFile, 'exercise content');

        $result = $service->resolveExerciseFilename($sourceFile);

        $this->assertSame('absolute-exercise.png', $result);
        $this->assertDirectoryExists($this->projectDir . '/public/uploads/exercises');
        $this->assertFileExists($this->projectDir . '/public/uploads/exercises/absolute-exercise.png');
    }
}