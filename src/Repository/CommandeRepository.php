<?php

namespace App\Repository;

use App\Entity\Commande;
use App\Entity\LigneCommande;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Commande>
 */
class CommandeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Commande::class);
    }

    /**
     * @return array{items: Commande[], total: int, pages: int, current_page: int, limit: int}
     */
    public function findPaginated(int $page = 1, int $limit = 10): array
    {
        $qb = $this->createQueryBuilder('c')
            ->orderBy('c.id', 'DESC');

        $total = (int) (clone $qb)
            ->select('COUNT(c.id)')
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
     * @return array{items: Commande[], total: int, pages: int, current_page: int, limit: int}
     */
    public function searchPaginated(?float $totalFilter = null, ?string $produitFilter = '', string $sortDate = 'desc', int $page = 1, int $limit = 10): array
    {
        $qb = $this->createQueryBuilder('c');

        if ($totalFilter !== null) {
            $qb->andWhere('c.total = :total')
                ->setParameter('total', $totalFilter);
        }

        if (!empty($produitFilter)) {
            $qb->leftJoin('c.lignesCommande', 'lc')
                ->andWhere('lc.nomProduit LIKE :produit')
                ->setParameter('produit', '%' . $produitFilter . '%');
        }

        $qb->orderBy('c.dateCommande', $sortDate === 'asc' ? 'ASC' : 'DESC');

        $total = (int) (clone $qb)
            ->select('COUNT(DISTINCT c.id)')
            ->getQuery()
            ->getSingleScalarResult();

        $pages = (int) ceil(max($total, 1) / $limit);
        if ($page < 1) {
            $page = 1;
        }
        if ($page > $pages) {
            $page = $pages;
        }

        $qb->select('DISTINCT c')
            ->setFirstResult(($page - 1) * $limit)
            ->setMaxResults($limit);

        return [
            'items' => $qb->getQuery()->getResult(),
            'total' => $total,
            'pages' => $pages,
            'current_page' => $page,
            'limit' => $limit,
        ];
    }

    public function countAll(): int
    {
        return (int) $this->createQueryBuilder('c')
            ->select('COUNT(c.id)')
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function sumRevenue(): float
    {
        $value = $this->createQueryBuilder('c')
            ->select('COALESCE(SUM(c.total), 0)')
            ->getQuery()
            ->getSingleScalarResult();

        return (float) ($value ?? 0);
    }

    /**
     * @return Commande[]
     */
    public function findSince(\DateTimeInterface $since): array
    {
        return $this->createQueryBuilder('c')
            ->andWhere('c.dateCommande >= :since')
            ->setParameter('since', $since)
            ->orderBy('c.dateCommande', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return array<int, array{nom: string, qty: int, revenue: float}>
     */
    public function findTopOrderedProducts(int $limit = 8): array
    {
        $rows = $this->getEntityManager()->createQueryBuilder()
            ->select('lc.nomProduit AS nom, SUM(lc.quantite) AS qty, SUM(lc.quantite * lc.prixUnitaire) AS revenue')
            ->from(LigneCommande::class, 'lc')
            ->groupBy('lc.nomProduit')
            ->orderBy('qty', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getArrayResult();

        return array_map(static fn(array $row): array => [
            'nom' => (string) ($row['nom'] ?? 'Produit'),
            'qty' => (int) ($row['qty'] ?? 0),
            'revenue' => (float) ($row['revenue'] ?? 0),
        ], $rows);
    }

    //    /**
    //     * @return Commande[] Returns an array of Commande objects
    //     */
    //    public function findByExampleField($value): array
    //    {
    //        return $this->createQueryBuilder('c')
    //            ->andWhere('c.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->orderBy('c.id', 'ASC')
    //            ->setMaxResults(10)
    //            ->getQuery()
    //            ->getResult()
    //        ;
    //    }

    //    public function findOneBySomeField($value): ?Commande
    //    {
    //        return $this->createQueryBuilder('c')
    //            ->andWhere('c.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->getQuery()
    //            ->getOneOrNullResult()
    //        ;
    //    }
}
