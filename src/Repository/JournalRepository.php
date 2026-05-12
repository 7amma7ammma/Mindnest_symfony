<?php

namespace App\Repository;

use App\Entity\Journal;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Journal>
 */
class JournalRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Journal::class);
    }

    /**
     * @return Journal[]
     */
    public function findFiltered(?string $search, string $sort = 'newest', ?User $user = null): array
    {
        $qb = $this->createQueryBuilder('j');

        if ($user !== null) {
            $qb->andWhere('j.user = :user')
                ->setParameter('user', $user);
        }

        if ($search) {
            $qb->andWhere('j.title LIKE :search OR j.content LIKE :search')
                ->setParameter('search', '%' . $search . '%');
        }

        if ('oldest' === $sort) {
            $qb->orderBy('j.date', 'ASC')
                ->addOrderBy('j.id', 'ASC');
        } elseif ('az' === $sort) {
            $qb->orderBy('j.title', 'ASC')
                ->addOrderBy('j.id', 'ASC');
        } elseif ('za' === $sort) {
            $qb->orderBy('j.title', 'DESC')
                ->addOrderBy('j.id', 'ASC');
        } else {
            $qb->orderBy('j.date', 'DESC')
                ->addOrderBy('j.id', 'DESC');
        }

        return $qb->getQuery()->getResult();
    }



    /**
     * @return list<array{mood: string, total: int}>
     */
    public function getMoodBreakdown(?User $user = null): array
    {
        $qb = $this->createQueryBuilder('j')
            ->select('j.mood AS mood, COUNT(j.id) AS total')
            ->andWhere('j.mood IS NOT NULL')
            ->andWhere("j.mood <> ''");

        if ($user !== null) {
            $qb->andWhere('j.user = :user')
                ->setParameter('user', $user);
        }

        return array_values(array_map(
            static fn (array $row): array => ['mood' => (string) $row['mood'], 'total' => (int) $row['total']],
            $qb->groupBy('j.mood')
                ->orderBy('total', 'DESC')
                ->addOrderBy('j.mood', 'ASC')
                ->getQuery()
                ->getArrayResult()
        ));
    }

    /**
     * Find word suggestions from all journal entries
     * @return array<int, array{text: string, count: int}>
     */
    public function findSuggestions(string $query, ?User $user = null): array
    {
        if (strlen($query) < 2) {
            return [];
        }

        $query = strtolower($query);

        $qb = $this->createQueryBuilder('j');
        $suggestions = [];
        $wordCounts = [];
        $displayWords = [];

        // Get all journals with content
        $qb->select('j.title', 'j.content')
            ->where('j.content IS NOT NULL OR j.title IS NOT NULL');

        if ($user !== null) {
            $qb->andWhere('j.user = :user')
                ->setParameter('user', $user);
        }

        $journals = $qb->getQuery()->getResult();

        // Extract words and count occurrences
        foreach ($journals as $journalRow) {
            $sourceText = trim(((string) ($journalRow['title'] ?? '')) . ' ' . ((string) ($journalRow['content'] ?? '')));
            preg_match_all('/[\p{L}\p{N}\'-]+/u', $sourceText, $matches);
            
            if (!empty($matches[0])) {
                foreach ($matches[0] as $word) {
                    $normalizedWord = mb_strtolower(trim($word, "'-"));
                    
                    // Only suggest words longer than 2 characters and matching the query
                    if (mb_strlen($normalizedWord) >= 2 && str_starts_with($normalizedWord, $query)) {
                        if (!isset($wordCounts[$normalizedWord])) {
                            $wordCounts[$normalizedWord] = 0;
                            $displayWords[$normalizedWord] = trim($word, "'-");
                        }
                        $wordCounts[$normalizedWord]++;
                    }
                }
            }
        }

        // Sort by frequency (descending) and convert to result format
        arsort($wordCounts);
        $wordCounts = array_slice($wordCounts, 0, 10); // Limit to 10 suggestions

        foreach ($wordCounts as $word => $count) {
            $suggestions[] = [
                'text' => $displayWords[$word] ?? $word,
                'count' => $count
            ];
        }

        return $suggestions;
    }

    /**
     * Get all journal entry dates for a given year and month
     * @return array<string> Array of dates with entries in 'Y-m-d' format
     */
    public function getJournalDatesForMonth(\DateTimeImmutable $date, ?User $user = null): array
    {
        $startOfMonth = $date->modify('first day of this month')->setTime(0, 0, 0);
        $endOfMonth = $date->modify('last day of this month')->setTime(23, 59, 59);

        $qb = $this->createQueryBuilder('j')
            ->select('j.date')
            ->where('j.date >= :startOfMonth AND j.date <= :endOfMonth')
            ->setParameter('startOfMonth', $startOfMonth)
            ->setParameter('endOfMonth', $endOfMonth);

        if ($user !== null) {
            $qb->andWhere('j.user = :user')
                ->setParameter('user', $user);
        }

        $journals = $qb->getQuery()->getResult();

        // Extract unique dates in 'Y-m-d' format
        $dates = [];
        foreach ($journals as $journal) {
            $dateKey = $journal['date']->format('Y-m-d');
            $dates[$dateKey] = true;
        }
        
        return array_keys($dates);
    }
}
