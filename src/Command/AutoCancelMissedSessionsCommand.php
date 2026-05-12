<?php

namespace App\Command;

use App\Repository\TherapySessionRepository;
use App\Service\SessionAutomationService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Scans for Scheduled sessions whose time window fully passed with no full attendance,
 * marks them Missed, and sends push notifications to both parties with
 * reschedule suggestions.
 *
 * Windows Task Scheduler (every 5 min):
 *   C:\xampp\php\php.exe bin/console app:session:auto-cancel
 */
#[AsCommand(
    name: 'app:session:auto-cancel',
    description: 'Marks scheduled sessions as missed when their window passes without both participants joining.',
)]
class AutoCancelMissedSessionsCommand extends Command
{
    public function __construct(
        private readonly TherapySessionRepository $sessionRepository,
        private readonly SessionAutomationService $sessionAutomation,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Preview without making changes.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io     = new SymfonyStyle($input, $output);
        $dryRun = (bool) $input->getOption('dry-run');

        if ($dryRun) {
            $io->note('DRY-RUN — no changes will be made.');
        }

        $missedSessions = $this->sessionRepository->findMissedSessionsForAutoCancel();

        if (count($missedSessions) === 0) {
            $io->success('No missed sessions found.');
            return Command::SUCCESS;
        }

        $io->info(sprintf('Found %d missed session(s).', count($missedSessions)));

        foreach ($missedSessions as $session) {
            $io->text(sprintf(
                '  Session #%d — %s with %s (was: %s)',
                $session->getId(),
                $session->getPsychologist()?->getName() ?? '?',
                $session->getPatient()?->getName() ?? '?',
                $session->getSessionDate()?->format('d M Y H:i') ?? '?',
            ));

            if (!$dryRun) {
                $this->sessionAutomation->autoCancelMissedSession($session);
            }
        }

        if (!$dryRun) {
            $io->success(sprintf('Marked %d session(s) as missed and sent notifications.', count($missedSessions)));
        } else {
            $io->success('Dry run complete: ' . count($missedSessions) . ' would be marked missed.');
        }

        return Command::SUCCESS;
    }
}

