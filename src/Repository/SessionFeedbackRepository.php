<?php

namespace App\Repository;

use App\Entity\SessionFeedback;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<SessionFeedback>
 */
class SessionFeedbackRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SessionFeedback::class);
    }

    /**
     * @return SessionFeedback[]
     */
    public function findForPatient(int $patientId): array
    {
        return $this->createQueryBuilder('f')
            ->leftJoin('f.session', 'session')
            ->leftJoin('session.psychologist', 'therapist')
            ->addSelect('session', 'therapist')
            ->andWhere('f.patientId = :patient')
            ->setParameter('patient', $patientId)
            ->orderBy('f.feedbackDate', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return SessionFeedback[]
     */
    public function findForTherapist(int $therapistId): array
    {
        return $this->createQueryBuilder('f')
            ->leftJoin('f.session', 'session')
            ->leftJoin('session.patient', 'patient')
            ->addSelect('session', 'patient')
            ->andWhere('session.psychologist = :therapist')
            ->setParameter('therapist', $therapistId)
            ->orderBy('f.feedbackDate', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function findOneForSessionAndPatient(int $sessionId, int $patientId): ?SessionFeedback
    {
        return $this->createQueryBuilder('f')
            ->leftJoin('f.session', 'session')
            ->addSelect('session')
            ->andWhere('session.id = :session')
            ->andWhere('f.patientId = :patient')
            ->setParameter('session', $sessionId)
            ->setParameter('patient', $patientId)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function getAverageRatingForPatient(int $patientId): ?float
    {
        $result = $this->createQueryBuilder('f')
            ->select('AVG(f.rating) AS avg_rating')
            ->andWhere('f.patientId = :patient')
            ->andWhere('f.rating IS NOT NULL')
            ->setParameter('patient', $patientId)
            ->getQuery()
            ->getSingleScalarResult();

        return $result ? round((float) $result, 1) : null;
    }

    public function getAverageRatingForTherapist(int $therapistId): ?float
    {
        $result = $this->createQueryBuilder('f')
            ->select('AVG(f.rating) AS avg_rating')
            ->leftJoin('f.session', 'session')
            ->andWhere('session.psychologist = :therapist')
            ->andWhere('f.rating IS NOT NULL')
            ->setParameter('therapist', $therapistId)
            ->getQuery()
            ->getSingleScalarResult();

        return $result ? round((float) $result, 1) : null;
    }

    /**
     * @return SessionFeedback[]
     */
    public function findAdminFiltered(string $search = '', string $minRating = '', string $maxRating = ''): array
    {
        $qb = $this->createQueryBuilder('f')
            ->leftJoin('f.session', 'session')
            ->leftJoin('session.patient', 'patient')
            ->leftJoin('session.psychologist', 'therapist')
            ->addSelect('session', 'patient', 'therapist')
            ->orderBy('f.feedbackDate', 'DESC');

        $search = trim($search);
        if ($search !== '') {
            $qb->andWhere('LOWER(patient.name) LIKE LOWER(:search) OR LOWER(therapist.name) LIKE LOWER(:search) OR LOWER(f.comment) LIKE LOWER(:search)')
                ->setParameter('search', '%' . $search . '%');
        }

        if ($minRating !== '') {
            $qb->andWhere('f.rating >= :min_rating')
                ->setParameter('min_rating', (int) $minRating);
        }

        if ($maxRating !== '') {
            $qb->andWhere('f.rating <= :max_rating')
                ->setParameter('max_rating', (int) $maxRating);
        }

        return $qb->getQuery()->getResult();
    }

    public function getAverageRating(): ?float
    {
        $result = $this->createQueryBuilder('f')
            ->select('AVG(f.rating) AS avg_rating')
            ->andWhere('f.rating IS NOT NULL')
            ->getQuery()
            ->getSingleScalarResult();

        return $result ? round((float) $result, 1) : null;
    }
}
