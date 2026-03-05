<?php

namespace App\Repository;

use App\Entity\Event;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Event>
 */
class EventRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Event::class);
    }

    public function add(Event $entity, bool $flush = false): void
    {
        $this->getEntityManager()->persist($entity);
        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function remove(Event $entity, bool $flush = false): void
    {
        $this->getEntityManager()->remove($entity);
        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    /**
     * @return Event[]
     */
    public function searchAdmin(?string $query, ?int $clubId, string $sort = 'DESC'): array
    {
        $qb = $this->createQueryBuilder('e')
            ->leftJoin('e.club', 'c')
            ->addSelect('c')
            ->orderBy('e.startsAt', strtoupper($sort) === 'ASC' ? 'ASC' : 'DESC');

        $q = trim((string) $query);
        if ($q !== '') {
            $qb->andWhere('LOWER(e.title) LIKE :q OR LOWER(e.description) LIKE :q OR LOWER(e.location) LIKE :q OR LOWER(c.name) LIKE :q')
                ->setParameter('q', '%' . mb_strtolower($q) . '%');
        }

        if ($clubId !== null) {
            $qb->andWhere('c.id = :clubId')
                ->setParameter('clubId', $clubId);
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * @return Event[]
     */
    public function searchFront(?string $query = null, ?int $clubId = null): array
    {
        $qb = $this->createQueryBuilder('e')
            ->leftJoin('e.club', 'c')
            ->addSelect('c')
            ->orderBy('e.startsAt', 'ASC');

        $q = trim((string) $query);
        if ($q !== '') {
            $qb->andWhere('LOWER(e.title) LIKE :q OR LOWER(e.description) LIKE :q OR LOWER(e.location) LIKE :q OR LOWER(c.name) LIKE :q')
                ->setParameter('q', '%' . mb_strtolower($q) . '%');
        }

        if ($clubId !== null) {
            $qb->andWhere('c.id = :clubId')
                ->setParameter('clubId', $clubId);
        }

        return $qb->getQuery()->getResult();
    }
}

