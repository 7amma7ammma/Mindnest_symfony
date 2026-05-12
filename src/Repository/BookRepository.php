<?php

namespace App\Repository;

use App\Entity\Book;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Book>
 */
class BookRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Book::class);
    }

    /**
     * @return list<Book>
     */
    public function findByQuery(string $query, int $limit = 10): array
    {
        return $this->createQueryBuilder('b')
            ->andWhere('b.title LIKE :query OR b.author LIKE :query OR b.description LIKE :query')
            ->setParameter('query', '%' . $query . '%')
            ->orderBy('b.createdAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * @param array<string, mixed> $bookData
     */
    public function findOrCreateFromGoogleBooks(array $bookData): Book
    {
        $book = $this->findOneBy(['googleBooksId' => $bookData['googleBooksId'] ?? null]);
        
        if (!$book) {
            $book = new Book();
            $book->setTitle($bookData['title'] ?? 'Unknown');
            $book->setAuthor($bookData['author'] ?? null);
            $book->setDescription($bookData['description'] ?? null);
            $book->setCoverImage($bookData['coverImage'] ?? null);
            $book->setGoogleBooksId($bookData['googleBooksId'] ?? null);
            $book->setIsbn($bookData['isbn'] ?? null);
            $book->setPreviewLink($bookData['previewLink'] ?? null);
            
            $this->getEntityManager()->persist($book);
            $this->getEntityManager()->flush();
        }
        
        return $book;
    }
}


