<?php

declare(strict_types=1);

namespace Infra\Symfony\Persistance\Doctrine\Repository;

use Infra\Symfony\Persistance\Doctrine\Entity\ClothesType;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @method ClothesType|null find($id, $lockMode = null, $lockVersion = null)
 * @method ClothesType|null findOneBy(array $criteria, array $orderBy = null)
 * @method ClothesType[]    findAll()
 * @method ClothesType[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class ClothesTypeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ClothesType::class);
    }


    /**
     * Types de pièces réellement utilisés, regroupés par catégorie pour un <select> :
     * ['Sur-vêtements' => [id => 'Boléro', ...], ...].
     *
     * @param bool $inCostumes true : seulement les types présents dans au moins un costume
     *
     * @return array<string, array<int, string>>
     */
    public function getChoicesGroupedByCategory(bool $inCostumes = false): array
    {
        $qb = $this->createQueryBuilder('t')
            ->select('t.id, t.name, category.name AS categoryName')
            ->leftJoin('t.type', 'category')
            ->innerJoin('t.clothesPieces', 'piece')
            ->groupBy('t.id, t.name, category.name')
            ->orderBy('category.name', 'ASC')
            ->addOrderBy('t.name', 'ASC');

        if ($inCostumes) {
            $qb->innerJoin('piece.clothesCostumePieces', 'costumePiece');
        }

        $choices = [];
        foreach ($qb->getQuery()->getArrayResult() as $row) {
            $choices[$row['categoryName'] ?? 'Autres'][$row['id']] = $row['name'];
        }

        return $choices;
    }

    // /**
    //  * @return ClothesType[] Returns an array of ClothesType objects
    //  */
    /*
    public function findByExampleField($value)
    {
        return $this->createQueryBuilder('c')
            ->andWhere('c.exampleField = :val')
            ->setParameter('val', $value)
            ->orderBy('c.id', 'ASC')
            ->setMaxResults(10)
            ->getQuery()
            ->getResult()
        ;
    }
    */

    /*
    public function findOneBySomeField($value): ?ClothesType
    {
        return $this->createQueryBuilder('c')
            ->andWhere('c.exampleField = :val')
            ->setParameter('val', $value)
            ->getQuery()
            ->getOneOrNullResult()
        ;
    }
    */
}
