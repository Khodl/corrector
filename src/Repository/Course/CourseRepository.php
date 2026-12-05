<?php

namespace App\Repository\Course;

use App\Entity\Course\Course;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Course>
 */
class CourseRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Course::class);
    }

    /**
     * @return Course[]
     */
    public function findAllOrdered(): array
    {
        return $this->createQueryBuilder('c')
            ->leftJoin('c.lessons', 'l')->addSelect('l')
            ->leftJoin('c.schoolClasses', 's')->addSelect('s')
            ->orderBy('c.title', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
