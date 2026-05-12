<?php

namespace App\Repository;

use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<User>
 */
class UserRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, User::class);
    }

    public function findByEmailAndPassword(string $email, string $password): ?User
    {
        return $this->createQueryBuilder('u')
            ->andWhere('LOWER(u.email) = LOWER(:email)')
            ->andWhere('u.password = :password')
            ->andWhere('u.status = :status')
            ->setParameter('email', trim($email))
            ->setParameter('password', $password)
            ->setParameter('status', true)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @return User[]
     */
    public function findByRole(string $role): array
    {
        return $this->createQueryBuilder('u')
            ->andWhere('u.role = :role')
            ->setParameter('role', $role)
            ->orderBy('u.name', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @param array{q?: scalar|null, role?: scalar|null, status?: scalar|null, verification?: scalar|null} $filters
     * @return User[]
     */
    public function findAdminFiltered(array $filters = []): array
    {
        $qb = $this->createQueryBuilder('u');

        $query = trim((string) ($filters['q'] ?? ''));
        if ($query !== '') {
            $qb->andWhere('LOWER(u.name) LIKE LOWER(:q) OR LOWER(u.email) LIKE LOWER(:q)')
                ->setParameter('q', '%' . $query . '%');
        }

        $role = trim((string) ($filters['role'] ?? ''));
        if ($role !== '') {
            $qb->andWhere('u.role = :role')
                ->setParameter('role', $role);
        }

        $status = (string) ($filters['status'] ?? '');
        if ($status !== '') {
            $qb->andWhere('u.status = :status')
                ->setParameter('status', $status === 'active');
        }

        $verification = trim((string) ($filters['verification'] ?? ''));
        if ($verification !== '') {
            $qb->andWhere('u.verificationStatus = :verification_status')
                ->setParameter('verification_status', $verification);
        }

        return $qb
            ->orderBy('u.createdAt', 'DESC')
            ->addOrderBy('u.id', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @param array{q?: scalar|null, role?: scalar|null, status?: scalar|null, verification?: scalar|null} $filters
     */
    public function findAdminFilteredQuery(array $filters): QueryBuilder
    {
        $qb = $this->createQueryBuilder('u');

        if (!empty($filters['q'])) {
            $qb->andWhere('u.name LIKE :q OR u.email LIKE :q')
                ->setParameter('q', '%' . $filters['q'] . '%');
        }
        if (!empty($filters['role'])) {
            $qb->andWhere('u.role = :role')->setParameter('role', $filters['role']);
        }
        if (($filters['status'] ?? '') !== '') {
            $qb->andWhere('u.status = :status')->setParameter('status', $filters['status'] === 'active');
        }
        if (!empty($filters['verification'])) {
            $qb->andWhere('u.verificationStatus = :vs')->setParameter('vs', $filters['verification']);
        }

        return $qb->orderBy('u.createdAt', 'DESC');
    }

    public function countPending(): int
    {
        return $this->count(['verificationStatus' => User::VERIFICATION_PENDING]);
    }

    /**
     * @return User[]
     */
    public function findApprovedTherapists(): array
    {
        return $this->createQueryBuilder('u')
            ->andWhere('u.role = :role')
            ->andWhere('u.status = :status')
            ->andWhere('u.verificationStatus = :verification_status')
            ->setParameter('role', 'THERAPIST')
            ->setParameter('status', true)
            ->setParameter('verification_status', User::VERIFICATION_APPROVED)
            ->orderBy('u.name', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
