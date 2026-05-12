<?php

namespace App\Command;

use App\Service\StreakService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:check-daily-streaks',
    description: 'Check and reset broken user streaks. Run this daily via cron job.',
)]
class CheckDailyStreaksCommand extends Command
{
    public function __construct(private StreakService $streakService)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $io->title('Checking Daily User Streaks');
        
        try {
            $results = $this->streakService->checkAndResetBrokenStreaks();

            $io->section('Results');
            $io->info(sprintf('Total streaks checked: %d', $results['checked']));
            $io->warning(sprintf('Streaks reset: %d', $results['reset']));

            if (!empty($results['message'])) {
                $io->section('Details');
                foreach ($results['message'] as $message) {
                    $io->writeln('  • ' . $message);
                }
            } else {
                $io->success('No streaks needed to be reset.');
            }

            return Command::SUCCESS;
        } catch (\Exception $e) {
            $io->error('Error checking streaks: ' . $e->getMessage());
            return Command::FAILURE;
        }
    }
}
