<?php

namespace App\Repository;

use App\Entity\ProjectSubmission;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ProjectSubmission>
 */
class ProjectSubmissionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ProjectSubmission::class);
    }

    public function add(ProjectSubmission $entity, bool $flush = false): void
    {
        $this->getEntityManager()->persist($entity);
        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function remove(ProjectSubmission $entity, bool $flush = false): void
    {
        $this->getEntityManager()->remove($entity);
        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    /**
     * @return ProjectSubmission[]
     */
    public function findSinceWithDetails(?\DateTimeInterface $since, int $limit = 8): array
    {
        $qb = $this->createQueryBuilder('s')
            ->leftJoin('s.project', 'p')->addSelect('p')
            ->leftJoin('s.student', 'u')->addSelect('u')
            ->orderBy('s.submittedAt', 'DESC')
            ->setMaxResults($limit);

        if ($since !== null) {
            $qb->andWhere('s.submittedAt > :since')
                ->setParameter('since', $since);
        }

        return $qb->getQuery()->getResult();
    }

    public function countSince(?\DateTimeInterface $since): int
    {
        $qb = $this->createQueryBuilder('s')
            ->select('COUNT(s.id)');

        if ($since !== null) {
            $qb->andWhere('s.submittedAt > :since')
                ->setParameter('since', $since);
        }

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    /**
     * @return ProjectSubmission[]
     */
    public function findAfterIdWithDetails(int $lastSeenId, int $limit = 8): array
    {
        return $this->createQueryBuilder('s')
            ->leftJoin('s.project', 'p')->addSelect('p')
            ->leftJoin('s.student', 'u')->addSelect('u')
            ->andWhere('s.id > :lastSeenId')
            ->setParameter('lastSeenId', $lastSeenId)
            ->orderBy('s.id', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function countAfterId(int $lastSeenId): int
    {
        return (int) $this->createQueryBuilder('s')
            ->select('COUNT(s.id)')
            ->andWhere('s.id > :lastSeenId')
            ->setParameter('lastSeenId', $lastSeenId)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function getLatestSubmissionId(): int
    {
        $value = $this->createQueryBuilder('s')
            ->select('MAX(s.id)')
            ->getQuery()
            ->getSingleScalarResult();

        return (int) ($value ?? 0);
    }

    /**
     * Recherche les soumissions d'un projet par texte (étudiant email ou réponse) et trie par date.
     * @param \App\Entity\Project $project
     * @param string|null $q
     * @param string|null $sort 'ASC'|'DESC'
     * @return ProjectSubmission[]
     */
    public function searchByProjectTextAndSort($project, ?string $q, ?string $sort = 'DESC'): array
    {
        $qb = $this->createQueryBuilder('ps')
            ->andWhere('ps.project = :project')
            ->setParameter('project', $project);

        if ($q) {
            $qb->leftJoin('ps.student', 'u')
                ->andWhere('u.email LIKE :q OR ps.textResponse LIKE :q')
                ->setParameter('q', '%' . $q . '%');
        }

        $order = strtoupper($sort) === 'ASC' ? 'ASC' : 'DESC';
        $qb->orderBy('ps.submittedAt', $order);

        return $qb->getQuery()->getResult();
    }
}
