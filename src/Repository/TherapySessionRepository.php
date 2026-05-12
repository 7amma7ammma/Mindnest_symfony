<?php

namespace App\Repository;

use App\Entity\TherapySession;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<TherapySession>
 *
 * TIMEZONE STRATEGY:
 *   Therapy sessions are handled as Tunisia wall-clock times.
 *   The database stores DATETIME without timezone, so calendar/status logic must
 *   avoid converting those values through the PHP default timezone.
 */
class TherapySessionRepository extends ServiceEntityRepository
{
    private const SESSION_TIMEZONE = 'Africa/Tunis';

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TherapySession::class);
    }

    // =========================================================================
    // Core status automation — called on every page load as a live sweep
    // =========================================================================

    /**
     * Resolves all past Scheduled sessions into their correct final status.
     *
     * Rules:
     *   patientJoinedAt IS NOT NULL AND therapistJoinedAt IS NOT NULL
     *     AND sessionDate < now  →  Completed
     *
     *   NOT both joined AND sessionDate + 120min < now  →  Missed
     *
     * Uses Tunisia wall-clock time.
     *
     * @return array{completed: int, missed: int}
     */
    public function resolvePassedSessionStatuses(): array
    {
        $em = $this->getEntityManager();
        $scheduledSessions = $this->createQueryBuilder('s')
            ->where('s.sessionStatus = :scheduled')
            ->setParameter('scheduled', 'Scheduled')
            ->getQuery()
            ->getResult();

        $completed = 0;
        $missed = 0;

        foreach ($scheduledSessions as $session) {
            if (!$session instanceof TherapySession) {
                continue;
            }

            if ($session->haveBothJoined()) {
                $session->setSessionStatus('Completed');
                ++$completed;
                continue;
            }

            if ($session->isWindowExpired()) {
                $session->setSessionStatus('Missed');
                $session->setCancelReason('no_show');
                if ($session->getCancelReasonCustom() === null) {
                    $session->setCancelReasonCustom('Automatically missed: the session window ended without both participants joining.');
                }
                ++$missed;
            }
        }

        if ($completed > 0 || $missed > 0) {
            $em->flush();
        }

        return ['completed' => $completed, 'missed' => $missed];
    }

    /**
     * @deprecated Use resolvePassedSessionStatuses() instead.
     */
    public function markPastScheduledSessionsCompleted(): int
    {
        $result = $this->resolvePassedSessionStatuses();
        return $result['completed'];
    }

    // =========================================================================
    // Missed session detection (for AutoCancelMissedSessionsCommand cron)
    // =========================================================================

    /**
     * Returns Scheduled sessions whose window has fully expired
     * and where not both participants joined.
     *
     * @return TherapySession[]
     */
    public function findMissedSessionsForAutoCancel(): array
    {
        $now = $this->nowInSessionTimezone();

        $candidates = $this->createQueryBuilder('s')
            ->leftJoin('s.psychologist', 'therapist')
            ->leftJoin('s.patient', 'patient')
            ->addSelect('therapist', 'patient')
            ->where('s.sessionStatus = :scheduled')
            ->andWhere('s.sessionDate < :now')
            ->setParameter('scheduled', 'Scheduled')
            ->setParameter('now', $now)
            ->getQuery()
            ->getResult();

        return array_values(array_filter(
            $candidates,
            static fn (TherapySession $s): bool =>
                $s->isWindowExpired() && !$s->haveBothJoined()
        ));
    }

    // =========================================================================
    // Reminder window (for SendSessionRemindersCommand cron)
    // =========================================================================

    /** @return TherapySession[] */
    public function findScheduledInWindow(
        \DateTimeInterface $windowStart,
        \DateTimeInterface $windowEnd,
    ): array {
        return $this->createQueryBuilder('s')
            ->where('s.sessionStatus = :status')
            ->andWhere('s.sessionDate >= :start')
            ->andWhere('s.sessionDate <= :end')
            ->andWhere('s.reminderSent = false')
            ->setParameter('status', 'Scheduled')
            ->setParameter('start', $windowStart)
            ->setParameter('end', $windowEnd)
            ->getQuery()
            ->getResult();
    }

    /**
     * Shared query source for the smart calendar + dynamic search experience.
     *
     * @param array<string, scalar|null> $filters
     * @return TherapySession[]
     */
    public function findExperienceSessions(string $scope, ?int $userId, array $filters = []): array
    {
        $qb = $this->createQueryBuilder('s')
            ->distinct()
            ->leftJoin('s.psychologist', 'therapist')
            ->leftJoin('s.patient', 'patient')
            ->leftJoin('s.feedbacks', 'feedback')
            ->addSelect('therapist', 'patient', 'feedback');

        if ($scope === 'patient' && $userId !== null) {
            $qb->andWhere('patient.id = :scope_user')->setParameter('scope_user', $userId);
        } elseif ($scope === 'therapist' && $userId !== null) {
            $qb->andWhere('therapist.id = :scope_user')->setParameter('scope_user', $userId);
        }

        $query = trim((string) ($filters['q'] ?? ''));
        if ($query !== '') {
            $qb->andWhere(
                'LOWER(patient.name) LIKE :experience_query
                 OR LOWER(therapist.name) LIKE :experience_query
                 OR LOWER(COALESCE(s.sessionNotes, \'\')) LIKE :experience_query
                 OR LOWER(COALESCE(s.cancelReasonCustom, \'\')) LIKE :experience_query'
            )->setParameter('experience_query', '%' . strtolower($query) . '%');
        }

        $status = trim((string) ($filters['status'] ?? ''));
        if ($status !== '') {
            $qb->andWhere('s.sessionStatus = :experience_status')
                ->setParameter('experience_status', $status);
        }

        $therapistFilter = trim((string) ($filters['therapist'] ?? ''));
        if ($therapistFilter !== '') {
            if (ctype_digit($therapistFilter)) {
                $qb->andWhere('therapist.id = :experience_therapist_id')
                    ->setParameter('experience_therapist_id', (int) $therapistFilter);
            } else {
                $qb->andWhere('LOWER(therapist.name) LIKE :experience_therapist_name')
                    ->setParameter('experience_therapist_name', '%' . strtolower($therapistFilter) . '%');
            }
        }

        $patientFilter = trim((string) ($filters['patient'] ?? ''));
        if ($patientFilter !== '') {
            if (ctype_digit($patientFilter)) {
                $qb->andWhere('patient.id = :experience_patient_id')
                    ->setParameter('experience_patient_id', (int) $patientFilter);
            } else {
                $qb->andWhere('LOWER(patient.name) LIKE :experience_patient_name')
                    ->setParameter('experience_patient_name', '%' . strtolower($patientFilter) . '%');
            }
        }

        $dateFrom = trim((string) ($filters['date_from'] ?? ''));
        if ($dateFrom !== '') {
            $qb->andWhere('s.sessionDate >= :experience_date_from')
                ->setParameter('experience_date_from', $this->dateInSessionTimezone($dateFrom));
        }

        $dateTo = trim((string) ($filters['date_to'] ?? ''));
        if ($dateTo !== '') {
            $qb->andWhere('s.sessionDate <= :experience_date_to')
                ->setParameter('experience_date_to', $this->dateInSessionTimezone($dateTo . ' 23:59:59'));
        }

        $feedbackState = trim((string) ($filters['feedback'] ?? ''));
        if ($feedbackState === 'flagged') {
            $qb->andWhere('(feedback.rating IS NOT NULL AND feedback.rating <= :flagged_rating) OR feedback.sentiment = :flagged_sentiment')
                ->setParameter('flagged_rating', 2)
                ->setParameter('flagged_sentiment', 'Negative');
        } elseif ($feedbackState === 'positive') {
            $qb->andWhere('(feedback.rating IS NOT NULL AND feedback.rating >= :positive_rating) OR feedback.sentiment = :positive_sentiment')
                ->setParameter('positive_rating', 4)
                ->setParameter('positive_sentiment', 'Positive');
        } elseif ($feedbackState === 'unrated') {
            $qb->andWhere('feedback.id IS NULL');
        }

        $sortMap = [
            'date' => 's.sessionDate',
            'status' => 's.sessionStatus',
            'duration' => 's.durationMinutes',
            'created' => 's.createdAt',
            'therapist' => 'therapist.name',
            'patient' => 'patient.name',
        ];

        $sort = trim((string) ($filters['sort'] ?? 'date'));
        $direction = strtoupper((string) ($filters['dir'] ?? 'ASC')) === 'DESC' ? 'DESC' : 'ASC';

        $qb->orderBy($sortMap[$sort] ?? 's.sessionDate', $direction)
            ->addOrderBy('s.sessionDate', 'ASC');

        return $qb->getQuery()->getResult();
    }

    // =========================================================================
    // Next scheduled session queries
    // =========================================================================

    public function findNextScheduledForPatient(int $patientId): ?TherapySession
    {
        $now = $this->nowInSessionTimezone();

        return $this->createQueryBuilder('s')
            ->leftJoin('s.psychologist', 'therapist')
            ->addSelect('therapist')
            ->andWhere('IDENTITY(s.patient) = :patient')
            ->andWhere('s.sessionStatus = :status')
            ->andWhere('s.sessionDate >= :now')
            ->setParameter('patient', $patientId)
            ->setParameter('status', 'Scheduled')
            ->setParameter('now', $now)
            ->orderBy('s.sessionDate', 'ASC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findNextScheduledForTherapist(int $therapistId): ?TherapySession
    {
        $now = $this->nowInSessionTimezone();

        return $this->createQueryBuilder('s')
            ->leftJoin('s.patient', 'patient')
            ->addSelect('patient')
            ->andWhere('IDENTITY(s.psychologist) = :therapist')
            ->andWhere('s.sessionStatus = :status')
            ->andWhere('s.sessionDate >= :now')
            ->setParameter('therapist', $therapistId)
            ->setParameter('status', 'Scheduled')
            ->setParameter('now', $now)
            ->orderBy('s.sessionDate', 'ASC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    // =========================================================================
    // Scheduling conflict detection
    // =========================================================================

    /** @return TherapySession[] */
    public function findOverlappingForTherapist(
        int $therapistId,
        \DateTimeInterface $newStart,
        \DateTimeInterface $newEnd,
        ?int $excludeSessionId = null
    ): array {
        return $this->findOverlappingByOwnerColumn(
            'psychologist_id',
            $therapistId,
            $newStart,
            $newEnd,
            $excludeSessionId,
        );
    }

    /** @return TherapySession[] */
    public function findOverlappingForPatient(
        int $patientId,
        \DateTimeInterface $newStart,
        \DateTimeInterface $newEnd,
        ?int $excludeSessionId = null
    ): array {
        return $this->findOverlappingByOwnerColumn(
            'user_id',
            $patientId,
            $newStart,
            $newEnd,
            $excludeSessionId,
        );
    }

    /** @return TherapySession[] */
    private function findOverlappingByOwnerColumn(
        string $ownerColumn,
        int $ownerId,
        \DateTimeInterface $newStart,
        \DateTimeInterface $newEnd,
        ?int $excludeSessionId
    ): array {
        if (!in_array($ownerColumn, ['psychologist_id', 'user_id'], true)) {
            throw new \InvalidArgumentException('Invalid schedule owner column.');
        }

        $newStart = $this->dateInSessionTimezone($newStart->format('Y-m-d H:i:s')) ?? \DateTimeImmutable::createFromInterface($newStart);
        $newEnd = $this->dateInSessionTimezone($newEnd->format('Y-m-d H:i:s')) ?? \DateTimeImmutable::createFromInterface($newEnd);

        $qb = $this->createQueryBuilder('s')
            ->andWhere('s.sessionStatus <> :cancelled')
            ->andWhere('s.sessionDate < :new_end')
            ->andWhere('DATE_ADD(s.sessionDate, s.durationMinutes, \'MINUTE\') > :new_start')
            ->setParameter('cancelled', 'Cancelled')
            ->setParameter('new_start', $newStart)
            ->setParameter('new_end', $newEnd)
            ->orderBy('s.sessionDate', 'ASC');

        if ($ownerColumn === 'psychologist_id') {
            $qb->andWhere('IDENTITY(s.psychologist) = :owner_id');
        } else {
            $qb->andWhere('IDENTITY(s.patient) = :owner_id');
        }

        if ($excludeSessionId !== null) {
            $qb->andWhere('s.id <> :exclude_id')
                ->setParameter('exclude_id', $excludeSessionId);
        }

        return $qb
            ->setParameter('owner_id', $ownerId)
            ->getQuery()
            ->getResult();
    }

    // =========================================================================
    // Standard queries
    // =========================================================================

    /** @return TherapySession[] */
    public function findByTherapist(int $therapistId): array
    {
        return $this->createQueryBuilder('s')
            ->leftJoin('s.patient', 'patient')
            ->leftJoin('s.feedbacks', 'feedback')
            ->addSelect('patient', 'feedback')
            ->andWhere('s.psychologist = :therapist')
            ->setParameter('therapist', $therapistId)
            ->orderBy('s.sessionDate', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @param array<string, scalar|null> $filters
     * @return TherapySession[]
     */
    public function findForPatientFiltered(int $patientId, array $filters): array
    {
        $qb = $this->createQueryBuilder('s')
            ->leftJoin('s.psychologist', 'therapist')
            ->addSelect('therapist')
            ->andWhere('s.patient = :patient')
            ->setParameter('patient', $patientId);

        $this->applyCommonFilters($qb, $filters);

        return $qb->getQuery()->getResult();
    }

    /**
     * @return array{total: int, scheduled: int, completed: int, cancelled: int, missed: int}
     */
    public function getStatsForPatient(int $patientId): array
    {
        $rows = $this->createQueryBuilder('s')
            ->select('s.sessionStatus AS status, COUNT(s.id) AS total_count')
            ->andWhere('s.patient = :patient')
            ->setParameter('patient', $patientId)
            ->groupBy('s.sessionStatus')
            ->getQuery()
            ->getArrayResult();

        $stats = ['total' => 0, 'scheduled' => 0, 'completed' => 0, 'cancelled' => 0, 'missed' => 0];

        foreach ($rows as $row) {
            $key   = strtolower((string) ($row['status'] ?? ''));
            $count = (int) ($row['total_count'] ?? 0);
            if (array_key_exists($key, $stats)) {
                $stats[$key] = $count;
            }
            $stats['total'] += $count;
        }

        return $stats;
    }

    /**
     * @param array<string, scalar|null> $filters
     * @return TherapySession[]
     */
    public function findAdminFiltered(array $filters): array
    {
        $qb = $this->createQueryBuilder('s')
            ->leftJoin('s.psychologist', 'therapist')
            ->leftJoin('s.patient', 'patient')
            ->leftJoin('s.feedbacks', 'feedback')
            ->addSelect('therapist', 'patient', 'feedback');

        $status = (string) ($filters['status'] ?? '');
        if ($status !== '') {
            $qb->andWhere('s.sessionStatus = :status')->setParameter('status', $status);
        }

        $therapistId = (string) ($filters['therapist'] ?? '');
        if ($therapistId !== '') {
            $qb->andWhere('therapist.id = :therapist_id')
               ->setParameter('therapist_id', (int) $therapistId);
        }

        $patientId = (string) ($filters['patient'] ?? '');
        if ($patientId !== '') {
            $qb->andWhere('patient.id = :patient_id')
               ->setParameter('patient_id', (int) $patientId);
        }

        $dateFrom = (string) ($filters['date_from'] ?? '');
        if ($dateFrom !== '') {
            $qb->andWhere('s.sessionDate >= :admin_date_from')
               ->setParameter('admin_date_from', $this->dateInSessionTimezone($dateFrom));
        }

        $dateTo = (string) ($filters['date_to'] ?? '');
        if ($dateTo !== '') {
            $qb->andWhere('s.sessionDate <= :admin_date_to')
               ->setParameter('admin_date_to', $this->dateInSessionTimezone($dateTo . ' 23:59:59'));
        }

        $sortMap = [
            'date'      => 's.sessionDate',
            'duration'  => 's.durationMinutes',
            'status'    => 's.sessionStatus',
            'created'   => 's.createdAt',
            'therapist' => 'therapist.name',
            'patient'   => 'patient.name',
        ];

        $sort      = (string) ($filters['sort'] ?? 'date');
        $direction = strtoupper((string) ($filters['dir'] ?? 'DESC')) === 'ASC' ? 'ASC' : 'DESC';
        $qb->orderBy($sortMap[$sort] ?? 's.sessionDate', $direction);

        return $qb->getQuery()->getResult();
    }

    /**
     * @param array<string, scalar|null> $filters
     */
    private function applyCommonFilters(QueryBuilder $qb, array $filters): void
    {
        $therapist = trim((string) ($filters['therapist'] ?? ''));
        if ($therapist !== '') {
            $qb->andWhere('LOWER(therapist.name) LIKE LOWER(:therapist)')
               ->setParameter('therapist', '%' . $therapist . '%');
        }

        $status = (string) ($filters['status'] ?? '');
        if ($status !== '') {
            $qb->andWhere('s.sessionStatus = :status')->setParameter('status', $status);
        }

        $duration = (string) ($filters['duration'] ?? '');
        if ($duration !== '') {
            $qb->andWhere('s.durationMinutes = :duration')
               ->setParameter('duration', (int) $duration);
        }

        $dateFrom = (string) ($filters['date_from'] ?? '');
        if ($dateFrom !== '') {
            $qb->andWhere('s.sessionDate >= :date_from')
               ->setParameter('date_from', $this->dateInSessionTimezone($dateFrom));
        }

        $dateTo = (string) ($filters['date_to'] ?? '');
        if ($dateTo !== '') {
            $qb->andWhere('s.sessionDate <= :date_to')
               ->setParameter('date_to', $this->dateInSessionTimezone($dateTo . ' 23:59:59'));
        }

        $sortMap = [
            'date'      => 's.sessionDate',
            'therapist' => 'therapist.name',
            'duration'  => 's.durationMinutes',
            'status'    => 's.sessionStatus',
        ];

        $sort      = (string) ($filters['sort'] ?? 'date');
        $direction = strtoupper((string) ($filters['dir'] ?? 'DESC')) === 'ASC' ? 'ASC' : 'DESC';
        $qb->orderBy($sortMap[$sort] ?? 's.sessionDate', $direction);
    }

    private function nowInSessionTimezone(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('now', new \DateTimeZone(self::SESSION_TIMEZONE));
    }

    private function dateInSessionTimezone(string $dateTime): ?\DateTimeImmutable
    {
        if (trim($dateTime) === '') {
            return null;
        }

        return new \DateTimeImmutable($dateTime, new \DateTimeZone(self::SESSION_TIMEZONE));
    }
}

