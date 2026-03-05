<?php

namespace App\Repository;

use App\Entity\Exam;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Exam>
 */
class ExamRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Exam::class);
    }


      /**
     * Find an exam by its ID.
     *
     * @param int $id
     * @return Exam|null
     */
    public function findById(int $id): ?Exam
    {
        return $this->createQueryBuilder('e')
            ->andWhere('e.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();
    }


    /**
     * Find all exams for a given course ID.
     *
     * @param int $coursId
     * @return Exam[]
     */
    public function findByCours(int $coursId): array
    {
        return $this->createQueryBuilder('e')
            ->andWhere('e.cours = :coursId')
            ->setParameter('coursId', $coursId)
            ->orderBy('e.dateCreation', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Find all available exams ordered by creation date descending.
     *
     * @return Exam[]
     */
    public function findAvailable(): array
    {
        return $this->createQueryBuilder('e')
            ->orderBy('e.dateCreation', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Search available exams by title, description, or course title.
     *
     * @return Exam[]
     */
    public function searchAvailable(string $query): array
    {
        $q = trim($query);
        if ($q === '') {
            return $this->findAvailable();
        }

        return $this->createQueryBuilder('e')
            ->leftJoin('e.cours', 'c')
            ->andWhere('LOWER(e.titre) LIKE :q OR LOWER(e.description) LIKE :q OR LOWER(c.titre) LIKE :q')
            ->setParameter('q', '%' . mb_strtolower($q) . '%')
            ->orderBy('e.dateCreation', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Find an exam with its related questions (optional join).
     *
     * @param int $examId
     * @return Exam|null
     */
    public function findWithQuestions(int $examId): ?Exam
    {
        return $this->createQueryBuilder('e')
            ->leftJoin('e.questions', 'q')
            ->addSelect('q')
            ->andWhere('e.id = :examId')
            ->setParameter('examId', $examId)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
