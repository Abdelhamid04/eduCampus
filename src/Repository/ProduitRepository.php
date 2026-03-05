<?php

namespace App\Repository;

use App\Entity\Produit;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Produit>
 */
class ProduitRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Produit::class);
    }

    /**
     * Recherche les produits avec filtres (nom, catégorie, type) et pagination
     * 
     * @param string $search Recherche par nom
     * @param string|null $categorie Filtre par catégorie
     * @param string|null $type Filtre par type
    * @param int $page Numéro de page (commençant à 1)
    * @param int $limit Nombre de produits par page
    * @param string $sortBy Option de tri: 'recent' (par défaut), 'prix_asc', 'prix_desc'
     * 
     * @return array ['produits' => Produit[], 'total' => int, 'pages' => int]
     */
    public function searchPaginated(?string $search = '', ?string $categorie = '', ?string $type = '', int $page = 1, int $limit = 12, string $sortBy = 'recent'): array
    {
        $qb = $this->createQueryBuilder('p');

        // Filtrer par nom (recherche partagée)
        if (!empty($search)) {
            $qb->andWhere('p.nom LIKE :search OR p.description LIKE :search')
                ->setParameter('search', '%' . $search . '%');
        }

        // Filtrer par catégorie
        if (!empty($categorie)) {
            $qb->andWhere('p.categorie = :categorie')
                ->setParameter('categorie', $categorie);
        }

        // Filtrer par type
        if (!empty($type)) {
            $qb->andWhere('p.type = :type')
                ->setParameter('type', $type);
        }

        // Compter le nombre total de résultats
        $totalQuery = clone $qb;
        $total = count($totalQuery->getQuery()->getResult());

        // Calculer le nombre de pages
        $pages = ceil($total / $limit);
        if ($pages < 1) {
            $pages = 1;
        }

        // Validation du numéro de page
        if ($page < 1) {
            $page = 1;
        }
        if ($page > $pages) {
            $page = $pages;
        }

        // Appliquer le tri
        switch ($sortBy) {
            case 'prix_asc':
                $qb->orderBy('p.prix', 'ASC');
                break;
            case 'prix_desc':
                $qb->orderBy('p.prix', 'DESC');
                break;
            case 'recent':
            default:
                $qb->orderBy('p.id', 'DESC');
                break;
        }

        // Appliquer la pagination
        $offset = ($page - 1) * $limit;
        $qb->setFirstResult($offset)
            ->setMaxResults($limit);

        return [
            'produits' => $qb->getQuery()->getResult(),
            'total' => $total,
            'pages' => $pages,
            'current_page' => $page,
            'limit' => $limit,
        ];
    }

    /**
     * Retourne toutes les catégories distinctes
     * 
     * @return array
     */
    public function findDistinctCategories(): array
    {
        $categories = $this->createQueryBuilder('p')
            ->select('DISTINCT p.categorie')
            ->where('p.categorie IS NOT NULL')
            ->orderBy('p.categorie', 'ASC')
            ->getQuery()
            ->getResult();
        
        // Extraire les valeurs des résultats
        return array_map(fn($cat) => $cat['categorie'], $categories);
    }

    /**
     * Retourne tous les types distincts
     * 
     * @return array
     */
    public function findDistinctTypes(): array
    {
        $types = $this->createQueryBuilder('p')
            ->select('DISTINCT p.type')
            ->where('p.type IS NOT NULL')
            ->orderBy('p.type', 'ASC')
            ->getQuery()
            ->getResult();
        
        // Extraire les valeurs des résultats
        return array_map(fn($type) => $type['type'], $types);
    }
    /**
     * Filtre les produits par type / catÃ©gorie et applique un tri.
     *
     * @param string|null $categorie
     * @param string|null $type
     * @param string $sortBy Option de tri: 'recent' (dÃ©faut), 'prix_asc', 'prix_desc'
     *
     * @return Produit[]
     */
    public function filterAndSort(?string $categorie = '', ?string $type = '', string $sortBy = 'recent'): array
    {
        $qb = $this->createQueryBuilder('p');

        if (!empty($categorie)) {
            $qb->andWhere('p.categorie = :categorie')
                ->setParameter('categorie', $categorie);
        }

        if (!empty($type)) {
            $qb->andWhere('p.type = :type')
                ->setParameter('type', $type);
        }

        switch ($sortBy) {
            case 'prix_asc':
                $qb->orderBy('p.prix', 'ASC');
                break;
            case 'prix_desc':
                $qb->orderBy('p.prix', 'DESC');
                break;
            case 'recent':
            default:
                $qb->orderBy('p.id', 'DESC');
                break;
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * Retourne les produits les moins chers.
     *
     * @param int $limit
     * @return Produit[]
     */
    public function findTopCheapest(int $limit = 5): array
    {
        return $this->createQueryBuilder('p')
            ->orderBy('p.prix', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * Retourne les produits les plus chers.
     *
     * @param int $limit
     * @return Produit[]
     */
    public function findTopExpensive(int $limit = 5): array
    {
        return $this->createQueryBuilder('p')
            ->orderBy('p.prix', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function countAll(): int
    {
        return (int) $this->createQueryBuilder('p')
            ->select('COUNT(p.id)')
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function averagePrice(): ?float
    {
        $result = $this->createQueryBuilder('p')
            ->select('AVG(p.prix)')
            ->getQuery()
            ->getSingleScalarResult();

        if ($result === null) {
            return null;
        }

        return (float) $result;
    }

    /**
     * Compte les produits par type.
     *
     * @return array<int, array{type: string, count: int}>
     */
    public function countByType(): array
    {
        return $this->createQueryBuilder('p')
            ->select('p.type AS type, COUNT(p.id) AS count')
            ->where('p.type IS NOT NULL')
            ->groupBy('p.type')
            ->orderBy('count', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Compte les produits par catégorie.
     *
     * @return array<int, array{categorie: string, count: int}>
     */
    public function countByCategorie(): array
    {
        return $this->createQueryBuilder('p')
            ->select('p.categorie AS categorie, COUNT(p.id) AS count')
            ->where('p.categorie IS NOT NULL')
            ->groupBy('p.categorie')
            ->orderBy('count', 'DESC')
            ->getQuery()
            ->getResult();
    }
}
