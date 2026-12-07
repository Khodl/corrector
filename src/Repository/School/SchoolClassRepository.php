<?php

namespace App\Repository\School;

use App\Entity\School\SchoolClass;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<SchoolClass>
 */
class SchoolClassRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SchoolClass::class);
    }

    /**
     * @return SchoolClass[]
     */
    public function findAllOrdered(): array
    {
        return $this->createQueryBuilder('c')
            ->leftJoin('c.students', 's')->addSelect('s')
            ->leftJoin('c.courses', 'co')->addSelect('co')
            ->orderBy('c.name', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
