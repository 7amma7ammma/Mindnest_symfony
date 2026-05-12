<?php

namespace App\Command;

use App\Repository\TherapySessionRepository;
use App\Service\SessionReminderService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Sends 30-minute reminders through push notification and email.
 */
#[AsCommand(
    name: 'app:session:reminders',
    description: 'Send 30-minute reminders for upcoming scheduled sessions.',
)]
class SendSessionRemindersCommand extends Command
{
    public function __construct(
        private readonly TherapySessionRepository $sessions,
        private readonly SessionReminderService $reminderService,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption(
            'session-id',
            null,
            InputOption::VALUE_REQUIRED,
            'Force-send the reminder for a specific session ID right now.'
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $forcedSessionId = $input->getOption('session-id');

        if ($forcedSessionId !== null) {
            return $this->sendForcedReminder((int) $forcedSessionId, $io);
        }

        $sent = $this->reminderService->sendDueReminders();

        if ($sent === 0) {
            $io->note('No sessions in the reminder window.');
            return Command::SUCCESS;
        }

        $io->success(sprintf('Reminders sent for %d session(s).', $sent));

        return Command::SUCCESS;
    }

    private function sendForcedReminder(int $sessionId, SymfonyStyle $io): int
    {
        $session = $this->sessions->find($sessionId);

        if ($session === null) {
            $io->error(sprintf('Session #%d was not found.', $sessionId));
            return Command::FAILURE;
        }

        if ($session->getSessionStatus() !== 'Scheduled') {
            $io->error(sprintf(
                'Session #%d is %s, so no reminder was sent.',
                $session->getId(),
                $session->getSessionStatus()
            ));
            return Command::FAILURE;
        }

        if ($this->reminderService->sendNow($session)) {

            $io->success(sprintf(
                'Reminder sent immediately for session #%d. This bypassed the 30-minute window for testing.',
                $session->getId()
            ));
        } else {
            $io->warning(sprintf(
                'Push notification was triggered for session #%d, but the email failed. The reminder remains retryable.',
                $session->getId()
            ));
        }

        return Command::SUCCESS;
    }
}
