<?php

namespace App\Repository;

use App\Entity\Avis;
use App\Entity\Produit;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Avis>
 */
class AvisRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Avis::class);
    }

    /**
     * @return array{count: int, avg: float}
     */
    public function getStatsForProduit(Produit $produit): array
    {
        $row = $this->createQueryBuilder('a')
            ->select('COUNT(a.id) AS cnt, COALESCE(AVG(a.note), 0) AS avg_note')
            ->where('a.produit = :produit')
            ->setParameter('produit', $produit)
            ->getQuery()
            ->getSingleResult();

        return [
            'count' => (int) ($row['cnt'] ?? 0),
            'avg' => round((float) ($row['avg_note'] ?? 0), 2),
        ];
    }

    /**
     * @return Avis[]
     */
    public function findLatestForProduit(Produit $produit, int $limit = 6): array
    {
        return $this->createQueryBuilder('a')
            ->andWhere('a.produit = :produit')
            ->setParameter('produit', $produit)
            ->orderBy('a.createdAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }
}
