<?php

namespace App\Service;

use Symfony\Contracts\HttpClient\HttpClientInterface;

class SudokuService
{
    public function __construct(
        private HttpClientInterface $httpClient,
    ) {
    }

    /**
     * @return array{difficulty:string,grid:list<list<int|null>>,solution:list<list<int|null>>}
     */
    public function generatePuzzle(): array
    {
        $response = $this->httpClient->request('GET', 'https://sudoku-api.vercel.app/api/dosuku', [
            'query' => [
                'query' => '{newboard(limit:1){grids{value,solution,difficulty}}}',
            ],
        ]);

        $payload = $response->toArray(false);
        $grid = $payload['newboard']['grids'][0] ?? null;

        if (!is_array($grid) || !isset($grid['value'], $grid['solution']) || !is_array($grid['value']) || !is_array($grid['solution'])) {
            throw new \RuntimeException('Could not generate a Sudoku puzzle right now.');
        }

        return [
            'difficulty' => (string) ($grid['difficulty'] ?? 'unknown'),
            'grid' => $this->normalizeGrid($grid['value']),
            'solution' => $this->normalizeGrid($grid['solution']),
        ];
    }

    /**
     * @param array<mixed> $rows
     * @return list<list<int|null>>
     */
    private function normalizeGrid(array $rows): array
    {
        $normalized = [];

        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }

            $normalizedRow = [];
            foreach ($row as $value) {
                $normalizedRow[] = is_numeric($value) ? (int) $value : null;
            }

            $normalized[] = $normalizedRow;
        }

        return $normalized;
    }

    /**
     * @param list<list<int|null>> $grid
     */
    public function formatPuzzleMessage(array $grid, string $difficulty = 'unknown'): string
    {
        $rows = [];

        foreach ($grid as $rowIndex => $row) {
            if ($rowIndex > 0 && $rowIndex % 3 === 0) {
                $rows[] = '------+-------+------';
            }

            $cells = [];
            foreach ($row as $colIndex => $value) {
                if ($colIndex > 0 && $colIndex % 3 === 0) {
                    $cells[] = '|';
                }

                $cells[] = $value === null || $value === 0 ? '.' : (string) $value;
            }

            $rows[] = implode(' ', $cells);
        }

        return "Sudoku challenge ({$difficulty})\n" . implode("\n", $rows);
    }
}
