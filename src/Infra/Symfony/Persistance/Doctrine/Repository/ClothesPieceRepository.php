<?php

declare(strict_types=1);

namespace Infra\Symfony\Persistance\Doctrine\Repository;

use Doctrine\ORM\QueryBuilder;
use Infra\Symfony\Persistance\Doctrine\Entity\ClothesPiece;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Infra\Symfony\Utils\SqlParameterBag;

/**
 * @method ClothesPiece|null find($id, $lockMode = null, $lockVersion = null)
 * @method ClothesPiece|null findOneBy(array $criteria, array $orderBy = null)
 * @method ClothesPiece[]    findAll()
 * @method ClothesPiece[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class ClothesPieceRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ClothesPiece::class);
    }

    public function search()
    {
        return $this->createQueryBuilder('c')
            ->orderBy('c.country', 'ASC')
            ->getQuery()
            ->getResult()
        ;
    }

    public function getCountryList(): array
    {
        $result = $this->createQueryBuilder('v')
            ->select('v.country')
            ->distinct()
            ->getQuery()
            ->getArrayResult() ;

        $countries = [];
        foreach ($result as $i) {
            $countries[] = $i['country'];
        }

        return $countries;
    }

    private function filterAllQueryBuilder(SqlParameterBag $params): QueryBuilder
    {
        /** @var QueryBuilder $query */
        $query = $this->createQueryBuilder('cp')
            ->leftJoin('cp.images', 'image')
            ->addSelect('image')
            ->leftJoin('cp.clotheType', 'clotheType')
            ->addSelect('clotheType')
            ->setFirstResult($params->getOffset())
            ->setMaxResults($params->getLimit());

        if ($params->has('search') && '' !== trim((string) $params->get('search'))) {
            $searchs = preg_split('/\s+/', trim((string) $params->get('search')));
            foreach ($searchs as $key => $search) {
                $search = iconv('UTF-8', 'UTF-8//IGNORE', $search);
                $query
                    ->andWhere(sprintf('(cp.name LIKE :search%1$d OR cp.code LIKE :search%1$d OR cp.description LIKE :search%1$d OR clotheType.name LIKE :search%1$d)', $key))
                    ->setParameter('search'.$key, '%'.$search.'%');
            }
        }

        if ($params->has('country') && strlen((string) $params->get('country')) > 0) {
            $query
                ->andWhere('cp.country = :country')
                ->setParameter('country', $params->get('country'));
        }

        if (in_array($params->get('gender'), ['M', 'F'], true)) {
            // gender est un tableau JSON (["F"], ["M"], ["F","M"])
            $query
                ->andWhere('cp.gender LIKE :gender')
                ->setParameter('gender', '%"'.$params->get('gender').'"%');
        }

        if ($params->has('type') && ctype_digit((string) $params->get('type'))) {
            $query
                ->andWhere('clotheType.id = :type')
                ->setParameter('type', (int) $params->get('type'));
        }

        if ($params->has('sections') && ctype_digit((string) $params->get('sections'))) {
            // MEMBER OF : filtre sans jointure sur les sections
            $query
                ->andWhere(':sections MEMBER OF cp.sections')
                ->setParameter('sections', (int) $params->get('sections'));
        }

        $query
            ->addOrderBy('cp.country', 'ASC')
            ->addOrderBy('cp.name', 'ASC')
            ->addOrderBy('image.position', 'ASC');
        foreach ($params->getOrderBy() as $key => $value) {
            $query->addOrderBy('cp.'.$key, $value);
        }

        return $query;
    }

    /**
     * @return mixed
     */
    public function filterAll(SqlParameterBag $params)
    {
        return $this
            ->filterAllQueryBuilder($params)
            ->getQuery()
            ->getResult();
    }

}
