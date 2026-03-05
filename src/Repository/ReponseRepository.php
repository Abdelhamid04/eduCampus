<?php

namespace App\Repository;

use App\Entity\Reponse;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Reponse>
 */
class ReponseRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Reponse::class);
    }

    /**
     * Recherche par texte et trie par dateCreation.
     * @param string|null $q
     * @param string|null $sort 'ASC' or 'DESC'
     * @return Reponse[]
     */
    public function searchByTextAndSort(?string $q, ?string $sort = 'DESC'): array
    {
        $qb = $this->createQueryBuilder('r');

        if ($q) {
            $qb->andWhere('r.texte LIKE :q')
               ->setParameter('q', '%'.$q.'%');
        }

        $order = strtoupper($sort) === 'ASC' ? 'ASC' : 'DESC';
        $qb->orderBy('r.dateCreation', $order);

        return $qb->getQuery()->getResult();
    }

//    /**
//     * @return Reponse[] Returns an array of Reponse objects
//     */
//    public function findByExampleField($value): array
//    {
//        return $this->createQueryBuilder('r')
//            ->andWhere('r.exampleField = :val')
//            ->setParameter('val', $value)
//            ->orderBy('r.id', 'ASC')
//            ->setMaxResults(10)
//            ->getQuery()
//            ->getResult()
//        ;
//    }

//    public function findOneBySomeField($value): ?Reponse
//    {
//        return $this->createQueryBuilder('r')
//            ->andWhere('r.exampleField = :val')
//            ->setParameter('val', $value)
//            ->getQuery()
//            ->getOneOrNullResult()
//        ;
//    }
}
