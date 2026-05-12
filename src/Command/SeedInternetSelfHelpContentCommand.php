<?php

namespace App\Command;

use App\Entity\Content;
use App\Repository\ContentRepository;
use App\Service\ContentAiService;
use App\Service\SelfHelpDiscoveryService;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:content:seed-internet',
    description: 'Seeds the content table with internet-sourced self-help items plus fake comments and votes.',
)]
class SeedInternetSelfHelpContentCommand extends Command
{
    public function __construct(
        private readonly SelfHelpDiscoveryService $discoveryService,
        private readonly ContentRepository $contentRepository,
        private readonly ContentAiService $contentAiService,
        private readonly Connection $connection,
        private readonly EntityManagerInterface $entityManager,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('count', null, InputOption::VALUE_REQUIRED, 'How many content items to seed.', 30)
            ->addOption('queries', null, InputOption::VALUE_REQUIRED, 'Comma-separated discovery queries to use.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $count = max(1, (int) $input->getOption('count'));
        $queries = $this->parseQueries((string) $input->getOption('queries'));

        $inserted = 0;
        $skipped = 0;
        $discoveryFailures = 0;
        $lastDiscoveryFailureMessage = '';

        for ($attempt = 0; $attempt < $count * 4 && $inserted < $count; $attempt++) {
            try {
                $suggestion = $this->discoveryService->fetchRandomSuggestion($queries);
            } catch (\Throwable $exception) {
                ++$discoveryFailures;
                $lastDiscoveryFailureMessage = trim($exception->getMessage()) !== ''
                    ? trim($exception->getMessage())
                    : 'Unknown discovery error.';
                continue;
            }

            $existing = $this->contentRepository->findOneBy(['sourceUrl' => $suggestion['sourceUrl']]);
            if ($existing instanceof Content) {
                ++$skipped;
                continue;
            }

            $content = $this->buildContentEntity($suggestion);
            $this->contentAiService->refreshContentInsights($content, false);

            $duplicate = $this->contentAiService->findNearDuplicate(
                $content,
                $this->contentRepository->findBy([], ['createdAt' => 'DESC', 'id' => 'DESC']),
                0.96
            );

            if ($duplicate !== null) {
                ++$skipped;
                continue;
            }

            $this->insertContentRow($content);

            ++$inserted;

            $io->text(sprintf(
                'Added %s (%s) via query "%s" using %s',
                $content->getTitle(),
                $content->getSourceUrl(),
                $suggestion['query'],
                $suggestion['discoveryMode']
            ));

            // Ensure repository reads include newly inserted rows for duplicate checks.
            $this->entityManager->clear();
        }

        if ($discoveryFailures > 0) {
            $io->note(sprintf(
                'Discovery failed %d time(s). Last reason: %s',
                $discoveryFailures,
                $lastDiscoveryFailureMessage
            ));
        }

        $io->success(sprintf(
            'Internet seed complete: %d inserted, %d skipped (duplicates/existing).',
            $inserted,
            $skipped
        ));

        return Command::SUCCESS;
    }

    /**
     * @return list<string>
     */
    private function parseQueries(string $raw): array
    {
        if (trim($raw) === '') {
            return [];
        }

        return array_values(array_filter(array_map(
            static fn (string $query): string => trim($query),
            explode(',', $raw)
        ), static fn (string $query): bool => $query !== ''));
    }

    /**
     * @param array{
     *     title:string,
     *     description:string,
     *     sourceUrl:string,
     *     imageUrl:?string,
     *     type:string,
     *     category:string,
    *     query:string,
    *     discoveryMode:string
     * } $suggestion
     */
    private function buildContentEntity(array $suggestion): Content
    {
        $createdAt = (new \DateTimeImmutable())->sub(new \DateInterval('P' . random_int(0, 90) . 'D'));

        $content = new Content();
        $content
            ->setTitle($suggestion['title'])
            ->setDescription($suggestion['description'])
            ->setType($suggestion['type'])
            ->setSourceUrl($suggestion['sourceUrl'])
            ->setCategory($suggestion['category'])
            ->setCreatedAt($createdAt)
            ->setImageUrl($suggestion['imageUrl'])
            ->setUpvotes(0)
            ->setDownvotes(0)
            ->setUpvotersJson('[]')
            ->setDownvotersJson('[]');

        return $content;
    }

    private function insertContentRow(Content $content): void
    {
        $this->connection->insert('content', [
            'title' => $content->getTitle(),
            'description' => $content->getDescription(),
            'type' => $content->getType(),
            'source_url' => $content->getSourceUrl(),
            'category' => $content->getCategory(),
            'created_at' => $content->getCreatedAt()?->format('Y-m-d H:i:s') ?? (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
            'image_url' => $content->getImageUrl(),
            'ai_summary' => $content->getAiSummary(),
            'ai_takeaways_json' => $content->getAiTakeawaysJson(),
            'embedding_json' => $content->getEmbeddingJson(),
            'ai_summary_updated_at' => $content->getAiSummaryUpdatedAt()?->format('Y-m-d H:i:s'),
            'upvotes' => $content->getUpvotes() ?? 0,
            'downvotes' => $content->getDownvotes() ?? 0,
            'upvoters_json' => $content->getUpvotersJson() ?? '[]',
            'downvoters_json' => $content->getDownvotersJson() ?? '[]',
        ]);
    }
}
