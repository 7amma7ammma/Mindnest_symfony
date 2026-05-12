<?php

namespace App\Tests\Service;

use App\Service\SudokuService;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

class SudokuServiceTest extends TestCase
{
    public function testGeneratePuzzleNormalizesReturnedGrid(): void
    {
        $response = $this->createMock(ResponseInterface::class);
        $response
            ->method('toArray')
            ->with(false)
            ->willReturn([
                'newboard' => [
                    'grids' => [[
                        'difficulty' => 'easy',
                        'value' => [
                            [1, 0, '3'],
                            [null, 5, 6],
                        ],
                        'solution' => [
                            [1, 2, 3],
                            [4, 5, 6],
                        ],
                    ]],
                ],
            ]);

        $httpClient = $this->createMock(HttpClientInterface::class);
        $httpClient->method('request')->willReturn($response);

        $service = new SudokuService($httpClient);

        $puzzle = $service->generatePuzzle();

        $this->assertSame('easy', $puzzle['difficulty']);
        $this->assertSame([[1, 0, 3], [null, 5, 6]], $puzzle['grid']);
        $this->assertSame([[1, 2, 3], [4, 5, 6]], $puzzle['solution']);
    }

    public function testFormatPuzzleMessageCreatesHumanReadableBoard(): void
    {
        $service = new SudokuService($this->createMock(HttpClientInterface::class));

        $message = $service->formatPuzzleMessage([
            [1, null, 3, 4, 5, 6, 7, 8, 9],
            [4, 5, 6, 7, 8, 9, 1, 2, 3],
            [7, 8, 9, 1, 2, 3, 4, 5, 6],
            [1, 2, 3, 4, 5, 6, 7, 8, 9],
        ], 'medium');

        $this->assertStringContainsString('Sudoku challenge (medium)', $message);
        $this->assertStringContainsString('1 . 3 | 4 5 6 | 7 8 9', $message);
        $this->assertStringContainsString('------+-------+------', $message);
    }
}
