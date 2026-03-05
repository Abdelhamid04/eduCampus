<?php

namespace App\Repository;

use App\Entity\Panier;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Panier>
 */
class PanierRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Panier::class);
    }

    /**
     * Récupère les paniers avec produits en left join pour éviter les erreurs
     * quand un produit référencé n'existe plus.
     *
     * @return Panier[]
     */
    public function findAllWithProduit(): array
    {
        return $this->createQueryBuilder('p')
            ->leftJoin('p.produit', 'prod')
            ->addSelect('prod')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return array{items: Panier[], total: int, pages: int, current_page: int, limit: int}
     */
    public function findPaginatedWithProduit(int $page = 1, int $limit = 10): array
    {
        $qb = $this->createQueryBuilder('p')
            ->leftJoin('p.produit', 'prod')
            ->addSelect('prod')
            ->orderBy('p.id', 'DESC');

        $total = (int) (clone $qb)
            ->select('COUNT(p.id)')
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
     * @return Panier[]
     */
    public function findByUserWithProduit(User $user): array
    {
        return $this->createQueryBuilder('p')
            ->leftJoin('p.produit', 'prod')
            ->addSelect('prod')
            ->andWhere('p.user = :user')
            ->setParameter('user', $user)
            ->orderBy('p.id', 'DESC')
            ->getQuery()
            ->getResult();
    }

    //    /**
    //     * @return Panier[] Returns an array of Panier objects
    //     */
    //    public function findByExampleField($value): array
    //    {
    //        return $this->createQueryBuilder('p')
    //            ->andWhere('p.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->orderBy('p.id', 'ASC')
    //            ->setMaxResults(10)
    //            ->getQuery()
    //            ->getResult()
    //        ;
    //    }

    //    public function findOneBySomeField($value): ?Panier
    //    {
    //        return $this->createQueryBuilder('p')
    //            ->andWhere('p.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->getQuery()
    //            ->getOneOrNullResult()
    //        ;
    //    }
}
