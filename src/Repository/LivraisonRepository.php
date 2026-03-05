<?php

namespace App\Repository;

use App\Entity\Livraison;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Livraison>
 */
class LivraisonRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Livraison::class);
    }

    /**
     * @return array{items: Livraison[], total: int, pages: int, current_page: int, limit: int}
     */
    public function findPaginatedWithCommande(int $page = 1, int $limit = 10): array
    {
        $qb = $this->createQueryBuilder('l')
            ->leftJoin('l.commande', 'c')
            ->addSelect('c')
            ->orderBy('l.id', 'DESC');

        $total = (int) (clone $qb)
            ->select('COUNT(l.id)')
            ->getQuery()
            ->getSingleScalarResult();

        $pages = (int) ceil(max($total, 1) / $limit);
        if ($page < 1) {
            $page = 1;
        }
        if ($page > $pages) {
            $page = $pages;
        }

        $qb->setFirstResult(($page - 1) * $limit)
            ->setMaxResults($limit);

        return [
            'items' => $qb->getQuery()->getResult(),
            'total' => $total,
            'pages' => $pages,
            'current_page' => $page,
            'limit' => $limit,
        ];
    }

    /**
     * @param int[] $commandeIds
     * @return array<int, Livraison> key = commande_id
     */
    public function findIndexedByCommandeIds(array $commandeIds): array
    {
        if ($commandeIds === []) {
            return [];
        }

        $rows = $this->createQueryBuilder('l')
            ->leftJoin('l.commande', 'c')
            ->addSelect('c')
            ->andWhere('c.id IN (:ids)')
            ->setParameter('ids', $commandeIds)
            ->getQuery()
            ->getResult();

        $indexed = [];
        foreach ($rows as $livraison) {
            $commandeId = $livraison->getCommande()?->getId();
            if ($commandeId !== null) {
                $indexed[$commandeId] = $livraison;
            }
        }

        return $indexed;
    }

    //    /**
    //     * @return Livraison[] Returns an array of Livraison objects
    //     */
    //    public function findByExampleField($value): array
    //    {
    //        return $this->createQueryBuilder('l')
    //            ->andWhere('l.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->orderBy('l.id', 'ASC')
    //            ->setMaxResults(10)
    //            ->getQuery()
    //            ->getResult()
    //        ;
    //    }

    //    public function findOneBySomeField($value): ?Livraison
    //    {
    //        return $this->createQueryBuilder('l')
    //            ->andWhere('l.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->getQuery()
    //            ->getOneOrNullResult()
    //        ;
    //    }
}
