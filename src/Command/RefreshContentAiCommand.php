<?php

namespace App\Command;

use App\Entity\Content;
use App\Repository\ContentRepository;
use App\Service\ContentAiService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:content:refresh-ai',
    description: 'Refreshes AI summaries and related-post embeddings for content items.',
)]
class RefreshContentAiCommand extends Command
{
    public function __construct(
        private readonly ContentRepository $contentRepository,
        private readonly ContentAiService $contentAiService,
        private readonly EntityManagerInterface $entityManager,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('id', null, InputOption::VALUE_REQUIRED, 'Refresh only one content item by id.')
            ->addOption('missing-only', null, InputOption::VALUE_NONE, 'Only refresh items that do not already have a stored summary and takeaways.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $onlyId = (int) $input->getOption('id');
        $missingOnly = (bool) $input->getOption('missing-only');

        $contents = $onlyId > 0
            ? array_filter([$this->contentRepository->find($onlyId)])
            : $this->contentRepository->findBy([], ['createdAt' => 'DESC', 'id' => 'DESC']);

        if ($contents === []) {
            $io->warning($onlyId > 0 ? 'No content item matched that id.' : 'No content items were found.');

            return Command::SUCCESS;
        }

        $processed = 0;
        $skipped = 0;

        /** @var Content $content */
        foreach ($contents as $content) {
            if (
                $missingOnly
                && trim((string) $content->getAiSummary()) !== ''
                && $content->getAiTakeaways() !== []
            ) {
                ++$skipped;
                continue;
            }

            $this->contentAiService->refreshContentInsights($content);
            ++$processed;

            if ($processed % 20 === 0) {
                $this->entityManager->flush();
            }
        }

        $this->entityManager->flush();

        $io->success(sprintf(
            'AI insights refreshed for %d content item(s). %d skipped.',
            $processed,
            $skipped,
        ));

        return Command::SUCCESS;
    }
}
