<?php

namespace App\Repository;

use App\Entity\UserStreak;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<UserStreak>
 */
class UserStreakRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, UserStreak::class);
    }

    public function findByUserAndType(User $user, string $streakType): ?UserStreak
    {
        return $this->findOneBy([
            'user' => $user,
            'streakType' => $streakType
        ]);
    }

    public function getOrCreate(User $user, string $streakType): UserStreak
    {
        $streak = $this->findByUserAndType($user, $streakType);

        if (!$streak) {
            $streak = new UserStreak();
            $streak->setUser($user);
            $streak->setStreakType($streakType);
            $streak->setCurrentStreak(0);
            $streak->setBestStreak(0);
        }

        return $streak;
    }

    /**
     * @return list<UserStreak>
     */
    public function findTopStreaks(string $streakType, int $limit = 10): array
    {
        return $this->createQueryBuilder('us')
            ->where('us.streakType = :streakType')
            ->setParameter('streakType', $streakType)
            ->orderBy('us.currentStreak', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }
}
