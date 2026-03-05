<?php

namespace App\Repository;

use App\Entity\Question;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Question>
 */
class QuestionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Question::class);
    }

    /**
     * Find all questions for a given exam ID.
     *
     * @param int $examId
     * @return Question[]
     */
    public function findByExam(int $examId): array
    {
        return $this->createQueryBuilder('q')
            ->andWhere('q.exam = :examId')
            ->setParameter('examId', $examId)
            ->orderBy('q.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Find a question by its ID.
     *
     * @param int $id
     * @return Question|null
     */
    public function findById(int $id): ?Question
    {
        return $this->createQueryBuilder('q')
            ->andWhere('q.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
