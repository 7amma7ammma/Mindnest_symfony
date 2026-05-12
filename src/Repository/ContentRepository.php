<?php

namespace App\Repository;

use App\Entity\Content;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Content>
 */
class ContentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Content::class);
    }

    /**
     * @return list<string>
     */
    public function findDistinctCategories(): array
    {
        $rows = $this->createQueryBuilder('c')
            ->select('DISTINCT c.category AS category')
            ->andWhere('c.category IS NOT NULL')
            ->andWhere("TRIM(c.category) <> ''")
            ->orderBy('c.category', 'ASC')
            ->getQuery()
            ->getArrayResult();

        return array_values(array_map(
            static fn (array $row): string => (string) ($row['category'] ?? ''),
            array_filter($rows, static fn (array $row): bool => trim((string) ($row['category'] ?? '')) !== ''),
        ));
    }

    /**
     * @return list<string>
     */
    public function findCategorySuggestions(string $query, int $limit = 12): array
    {
        $qb = $this->createQueryBuilder('c')
            ->select('DISTINCT c.category AS category')
            ->andWhere('c.category IS NOT NULL')
            ->andWhere("TRIM(c.category) <> ''")
            ->setMaxResults($limit)
            ->orderBy('c.category', 'ASC');

        $needle = mb_strtolower(trim($query));
        if ($needle !== '') {
            $qb
                ->andWhere('LOWER(c.category) LIKE :query')
                ->setParameter('query', '%' . $needle . '%');
        }

        $rows = $qb->getQuery()->getArrayResult();

        return array_values(array_map(
            static fn (array $row): string => (string) ($row['category'] ?? ''),
            array_filter($rows, static fn (array $row): bool => trim((string) ($row['category'] ?? '')) !== ''),
        ));
    }

    public function createCatalogQueryBuilder(
        string $query = '',
        string $type = 'All',
        string $category = 'All',
        string $sort = 'latest',
        bool $includeSource = false
    ): QueryBuilder {
        $qb = $this->createQueryBuilder('c');
        $normalizedQuery = mb_strtolower(trim($query));
        $sortMode = $this->normalizeSort($sort, $normalizedQuery !== '');

        if ($type !== 'All') {
            $normalizedType = match ($type) {
                'Video' => 'video',
                'Podcast' => 'podcast',
                default => 'article',
            };

            $qb
                ->andWhere('LOWER(c.type) LIKE :type')
                ->setParameter('type', '%' . $normalizedType . '%');
        }

        if ($category !== 'All') {
            $qb
                ->andWhere('c.category = :category')
                ->setParameter('category', $category);
        }

        if ($normalizedQuery !== '') {
            $phraseKey = '%' . $normalizedQuery . '%';
            $scoreParts = [
                'CASE WHEN LOWER(c.title) LIKE :phrase THEN 160 ELSE 0 END',
                'CASE WHEN LOWER(c.category) LIKE :phrase THEN 110 ELSE 0 END',
                'CASE WHEN LOWER(c.description) LIKE :phrase THEN 70 ELSE 0 END',
                'CASE WHEN LOWER(c.aiSummary) LIKE :phrase THEN 60 ELSE 0 END',
                'CASE WHEN LOWER(c.type) LIKE :phrase THEN 35 ELSE 0 END',
            ];
            $matchParts = [
                'LOWER(c.title) LIKE :phrase',
                'LOWER(c.category) LIKE :phrase',
                'LOWER(c.description) LIKE :phrase',
                'LOWER(c.aiSummary) LIKE :phrase',
                'LOWER(c.type) LIKE :phrase',
            ];

            if ($includeSource) {
                $scoreParts[] = 'CASE WHEN LOWER(c.sourceUrl) LIKE :phrase THEN 25 ELSE 0 END';
                $matchParts[] = 'LOWER(c.sourceUrl) LIKE :phrase';
            }

            $qb->setParameter('phrase', $phraseKey);

            foreach ($this->tokenizeQuery($normalizedQuery) as $index => $token) {
                $parameter = 'token_' . $index;
                $qb->setParameter($parameter, '%' . $token . '%');

                $scoreParts[] = sprintf('CASE WHEN LOWER(c.title) LIKE :%1$s THEN 40 ELSE 0 END', $parameter);
                $scoreParts[] = sprintf('CASE WHEN LOWER(c.category) LIKE :%1$s THEN 28 ELSE 0 END', $parameter);
                $scoreParts[] = sprintf('CASE WHEN LOWER(c.description) LIKE :%1$s THEN 18 ELSE 0 END', $parameter);
                $scoreParts[] = sprintf('CASE WHEN LOWER(c.aiSummary) LIKE :%1$s THEN 14 ELSE 0 END', $parameter);

                $matchParts[] = sprintf('LOWER(c.title) LIKE :%1$s', $parameter);
                $matchParts[] = sprintf('LOWER(c.category) LIKE :%1$s', $parameter);
                $matchParts[] = sprintf('LOWER(c.description) LIKE :%1$s', $parameter);
                $matchParts[] = sprintf('LOWER(c.aiSummary) LIKE :%1$s', $parameter);

                if ($includeSource) {
                    $scoreParts[] = sprintf('CASE WHEN LOWER(c.sourceUrl) LIKE :%1$s THEN 8 ELSE 0 END', $parameter);
                    $matchParts[] = sprintf('LOWER(c.sourceUrl) LIKE :%1$s', $parameter);
                }
            }

            $qb
                ->addSelect('(' . implode(' + ', $scoreParts) . ') AS HIDDEN relevanceScore')
                ->andWhere('(' . implode(' OR ', $matchParts) . ')');
        }

        $this->applySort($qb, $sortMode, $normalizedQuery !== '');

        return $qb;
    }

    /**
     * @return Content[]
     */
    public function findSearchSuggestions(string $query, int $limit = 8): array
    {
        return $this->createCatalogQueryBuilder($query, 'All', 'All', 'relevance', true)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<string>
     */
    private function tokenizeQuery(string $query): array
    {
        $tokens = preg_split('/\s+/', trim($query)) ?: [];
        $tokens = array_values(array_filter(array_map(static fn (string $token): string => trim($token), $tokens), static fn (string $token): bool => $token !== ''));

        return array_slice(array_values(array_unique($tokens)), 0, 6);
    }

    private function normalizeSort(string $sort, bool $hasQuery): string
    {
        $allowed = ['latest', 'oldest', 'score', 'upvotes', 'title_asc', 'title_desc', 'relevance'];
        if (!in_array($sort, $allowed, true)) {
            return $hasQuery ? 'relevance' : 'latest';
        }

        if ($sort === 'relevance' && !$hasQuery) {
            return 'latest';
        }

        return $sort;
    }

    private function applySort(QueryBuilder $qb, string $sort, bool $hasQuery): void
    {
        if ($sort === 'relevance' && $hasQuery) {
            $qb
                ->orderBy('relevanceScore', 'DESC')
                ->addOrderBy('c.createdAt', 'DESC')
                ->addOrderBy('c.id', 'DESC');

            return;
        }

        if ($sort === 'score') {
            $qb
                ->addSelect('(COALESCE(c.upvotes, 0) - COALESCE(c.downvotes, 0)) AS HIDDEN scoreSort')
                ->orderBy('scoreSort', 'DESC')
                ->addOrderBy('c.createdAt', 'DESC');

            return;
        }

        match ($sort) {
            'oldest' => $qb->orderBy('c.createdAt', 'ASC')->addOrderBy('c.id', 'ASC'),
            'upvotes' => $qb->orderBy('c.upvotes', 'DESC')->addOrderBy('c.createdAt', 'DESC'),
            'title_asc' => $qb->orderBy('c.title', 'ASC')->addOrderBy('c.createdAt', 'DESC'),
            'title_desc' => $qb->orderBy('c.title', 'DESC')->addOrderBy('c.createdAt', 'DESC'),
            default => $qb->orderBy('c.createdAt', 'DESC')->addOrderBy('c.id', 'DESC'),
        };
    }
}
