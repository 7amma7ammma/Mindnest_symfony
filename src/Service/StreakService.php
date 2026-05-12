<?php

namespace App\Service;

use App\Entity\User;
use App\Entity\UserStreak;
use App\Repository\UserStreakRepository;
use Doctrine\ORM\EntityManagerInterface;

class StreakService
{
    public function __construct(
        private UserStreakRepository $streakRepository,
        private EntityManagerInterface $entityManager
    ) {}

    /**
     * Record a journal entry activity and update streak
     */
    public function recordJournalActivity(User $user, ?\DateTimeInterface $activityDate = null): void
    {
        $this->updateStreak($user, UserStreak::JOURNAL_STREAK, $activityDate);
    }

    /**
     * Record a quiz completion activity and update streak
     */
    public function recordQuizActivity(User $user, ?\DateTimeInterface $activityDate = null): void
    {
        $this->updateStreak($user, UserStreak::QUIZ_STREAK, $activityDate);
    }

    /**
     * Update streak based on activity type
     */
    private function updateStreak(User $user, string $streakType, ?\DateTimeInterface $activityDate = null): void
    {
        $streak = $this->streakRepository->getOrCreate($user, $streakType);
        // Use provided date or current date
        if ($activityDate instanceof \DateTimeImmutable) {
            $today = $activityDate;
        } elseif ($activityDate instanceof \DateTime) {
            $today = \DateTimeImmutable::createFromMutable($activityDate);
        } else {
            $today = new \DateTimeImmutable();
        }
        $todayDate = $today->format('Y-m-d');

        // If last activity was today, don't count twice
        if ($streak->getLastActivityDate()) {
            $lastDate = $streak->getLastActivityDate()->format('Y-m-d');
            if ($lastDate === $todayDate) {
                return;
            }
        }

        // Check if last activity was yesterday (streak continues)
        if ($streak->getLastActivityDate()) {
            $lastDate = \DateTimeImmutable::createFromInterface($streak->getLastActivityDate());
            $daysDiff = $today->diff($lastDate)->days;

            if ($daysDiff === 1) {
                // Streak continues - increment
                $streak->setCurrentStreak($streak->getCurrentStreak() + 1);
            } elseif ($daysDiff > 1) {
                // Streak broken - reset to 1
                $streak->setCurrentStreak(1);
            }
        } else {
            // First activity - start streak
            $streak->setCurrentStreak(1);
        }

        // Update best streak if current exceeds it
        if ($streak->getCurrentStreak() > $streak->getBestStreak()) {
            $streak->setBestStreak($streak->getCurrentStreak());
        }

        // Convert DateTimeImmutable to DateTime for database storage
        $streak->setLastActivityDate(\DateTime::createFromImmutable($today));
        $streak->setUpdatedAt(new \DateTime());

        $this->entityManager->persist($streak);
        $this->entityManager->flush();
    }

    /**
     * Check all user streaks daily and reset broken ones
     * Run via console command: php bin/console app:check-daily-streaks
     *
     * @return array{checked:int, reset:int, message:list<string>}
     */
    public function checkAndResetBrokenStreaks(): array
    {
        $results = [
            'checked' => 0,
            'reset' => 0,
            'message' => []
        ];

        $today = new \DateTimeImmutable();
        $yesterday = $today->modify('-1 day');
        $yesterdayDate = $yesterday->format('Y-m-d');

        // Get all streaks with activity before yesterday
        $streaks = $this->entityManager->createQueryBuilder()
            ->select('us')
            ->from('App\Entity\UserStreak', 'us')
            ->where('us.lastActivityDate IS NOT NULL')
            ->andWhere('us.lastActivityDate < :yesterday')
            ->setParameter('yesterday', new \DateTime($yesterdayDate))
            ->getQuery()
            ->getResult();

        foreach ($streaks as $streak) {
            $results['checked']++;
            
            if ($streak->getCurrentStreak() > 0) {
                $results['reset']++;
                $results['message'][] = sprintf(
                    'User %d %s streak broken: %d days → 0',
                    $streak->getUser()->getId(),
                    $streak->getStreakType(),
                    $streak->getCurrentStreak()
                );

                $streak->setCurrentStreak(0);
                $this->entityManager->persist($streak);
            }
        }

        $this->entityManager->flush();

        return $results;
    }

    /**
     * Get user's current streaks
     *
     * @return array{journal:UserStreak|null, quiz:UserStreak|null}
     */
    public function getUserStreaks(User $user): array
    {
        return [
            'journal' => $this->streakRepository->findByUserAndType($user, UserStreak::JOURNAL_STREAK),
            'quiz' => $this->streakRepository->findByUserAndType($user, UserStreak::QUIZ_STREAK),
        ];
    }

    /**
     * Get leaderboard by streak type
     *
     * @return list<UserStreak>
     */
    public function getLeaderboard(string $streakType, int $limit = 10): array
    {
        return $this->streakRepository->findTopStreaks($streakType, $limit);
    }
}
