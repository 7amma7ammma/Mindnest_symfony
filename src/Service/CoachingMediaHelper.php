<?php

namespace App\Service;

use Symfony\Component\HttpKernel\KernelInterface;

class CoachingMediaHelper
{
    public function __construct(private readonly KernelInterface $kernel)
    {
    }

    public function resolvePlanFilename(?string $storedPath): ?string
    {
        return $this->resolveFilename($storedPath, 'plans');
    }

    public function resolveExerciseFilename(?string $storedPath): ?string
    {
        return $this->resolveFilename($storedPath, 'exercises');
    }

    private function resolveFilename(?string $storedPath, string $folder): ?string
    {
        $normalized = trim((string) $storedPath);
        if ($normalized === '') {
            return null;
        }

        $filename = basename(str_replace('\\', '/', $normalized));
        if ($filename === '' || $filename === '.' || $filename === '..') {
            return null;
        }

        $targetDirectory = $this->kernel->getProjectDir() . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . $folder;
        $targetPath = $targetDirectory . DIRECTORY_SEPARATOR . $filename;

        if (is_file($targetPath)) {
            return $filename;
        }

        if ($this->isAbsolutePath($normalized) && is_file($normalized)) {
            if (!is_dir($targetDirectory)) {
                @mkdir($targetDirectory, 0777, true);
            }

            @copy($normalized, $targetPath);

            if (is_file($targetPath)) {
                return $filename;
            }
        }

        return null;
    }

    private function isAbsolutePath(string $path): bool
    {
        return (bool) preg_match('~^[A-Za-z]:\\\\|^/|^\\\\\\\\~', $path);
    }
}
