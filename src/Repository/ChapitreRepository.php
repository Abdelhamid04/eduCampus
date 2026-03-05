<?php

namespace App\Repository;

use App\Entity\Chapitre;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;


class ChapitreRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Chapitre::class);
    }




public function searchAndSort(?string $search, ?string $sort, ?string $order): array
{
    $qb = $this->createQueryBuilder('c');

    if ($search) {
        $qb->andWhere('c.titre LIKE :search OR c.id LIKE :search OR c.ordre LIKE :search')
           ->setParameter('search', '%' . $search . '%');
    }

    if (!in_array($sort, ['id', 'ordre'])) {
        $sort = 'id';
    }

    $qb->orderBy('c.' . $sort, $order === 'DESC' ? 'DESC' : 'ASC');

    return $qb->getQuery()->getResult();
}

}

