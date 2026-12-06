<?php

declare(strict_types=1);

namespace Infra\Symfony\Persistance\Doctrine\Repository;

use Infra\Symfony\Persistance\Doctrine\Entity\ClothesCostume;
use Infra\Symfony\Persistance\Doctrine\Entity\ClothesCostumePiece;
use Infra\Symfony\Utils\SqlParameterBag;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @method ClothesCostume|null find($id, $lockMode = null, $lockVersion = null)
 * @method ClothesCostume|null findOneBy(array $criteria, array $orderBy = null)
 * @method ClothesCostume[]    findAll()
 * @method ClothesCostume[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class ClothesCostumeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ClothesCostume::class);
    }

    /** @return string[] codes ISO des pays ayant au moins un costume */
    public function getCountryList(): array
    {
        $rows = $this->createQueryBuilder('c')
            ->select('DISTINCT c.country')
            ->where('c.country IS NOT NULL')
            ->getQuery()
            ->getArrayResult();

        return array_column($rows, 'country');
    }

    /**
     * Costumes filtrés (recherche, pays, sexe, type de pièce), avec leurs pièces
     * et photos chargées en une requête pour la vignette.
     *
     * @return ClothesCostume[]
     */
    public function filterAll(SqlParameterBag $params): array
    {
        $query = $this->createQueryBuilder('c')
            ->leftJoin('c.clothesCostumePieces', 'costumePiece')
            ->addSelect('costumePiece')
            ->leftJoin('costumePiece.piece', 'piece')
            ->addSelect('piece')
            ->leftJoin('piece.images', 'image')
            ->addSelect('image');

        if ($params->has('search') && '' !== trim((string) $params->get('search'))) {
            foreach (preg_split('/\s+/', trim((string) $params->get('search'))) as $key => $search) {
                $search = iconv('UTF-8', 'UTF-8//IGNORE', $search);
                $query
                    ->andWhere(sprintf('(c.name LIKE :search%1$d OR c.code LIKE :search%1$d OR c.description LIKE :search%1$d OR c.area LIKE :search%1$d OR c.city LIKE :search%1$d)', $key))
                    ->setParameter('search'.$key, '%'.$search.'%');
            }
        }

        if ($params->has('country') && strlen((string) $params->get('country')) > 0) {
            $query
                ->andWhere('c.country = :country')
                ->setParameter('country', $params->get('country'));
        }

        if (in_array($params->get('gender'), ['M', 'F'], true)) {
            $query
                ->andWhere('c.gender LIKE :gender')
                ->setParameter('gender', '%"'.$params->get('gender').'"%');
        }

        if ($params->has('type') && ctype_digit((string) $params->get('type'))) {
            // Sous-requête : on garde toutes les pièces du costume dans le résultat
            $sub = $this->getEntityManager()->createQueryBuilder()
                ->select('1')
                ->from(ClothesCostumePiece::class, 'ccp')
                ->join('ccp.piece', 'ccpPiece')
                ->where('ccp.costume = c')
                ->andWhere('IDENTITY(ccpPiece.clotheType) = :type');
            $query
                ->andWhere($query->expr()->exists($sub->getDQL()))
                ->setParameter('type', (int) $params->get('type'));
        }

        return $query
            ->orderBy('c.country', 'ASC')
            ->addOrderBy('c.name', 'ASC')
            ->addOrderBy('image.position', 'ASC')
            ->getQuery()
            ->getResult();
    }

    // /**
    //  * @return ClothesCostume[] Returns an array of ClothesCostume objects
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
    public function findOneBySomeField($value): ?ClothesPiece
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
