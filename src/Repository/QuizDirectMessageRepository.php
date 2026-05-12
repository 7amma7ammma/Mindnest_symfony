<?php

namespace App\Repository;

use App\Entity\Quiz;
use App\Entity\QuizDirectMessage;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<QuizDirectMessage>
 */
class QuizDirectMessageRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, QuizDirectMessage::class);
    }

    /**
     * @return list<QuizDirectMessage>
     */
    public function findConversation(Quiz $quiz, User $left, User $right): array
    {
        [$participantOne, $participantTwo] = $this->normalizeParticipants($left, $right);

        return $this->createQueryBuilder('m')
            ->andWhere('m.quiz = :quiz')
            ->andWhere('m.participantOne = :participantOne')
            ->andWhere('m.participantTwo = :participantTwo')
            ->setParameter('quiz', $quiz)
            ->setParameter('participantOne', $participantOne)
            ->setParameter('participantTwo', $participantTwo)
            ->orderBy('m.createdAt', 'ASC')
            ->addOrderBy('m.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return array{0: User, 1: User}
     */
    public function normalizeParticipants(User $left, User $right): array
    {
        return ($left->getId() ?? 0) <= ($right->getId() ?? 0)
            ? [$left, $right]
            : [$right, $left];
    }
}
