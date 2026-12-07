<?php

namespace App\Repository\Assessment;

use App\Entity\Assessment\Submission;
use App\Entity\School\Student;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UuidType;

/**
 * @extends ServiceEntityRepository<Submission>
 */
class SubmissionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Submission::class);
    }

    /**
     * Every submission the student handed in, alone or in a group, oldest first.
     *
     * @return Submission[]
     */
    public function findByStudent(Student $student): array
    {
        return $this->ofStudent($student)
            ->orderBy('s.createdAt', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * The submissions the student handed in alone: they would be left without any student if the student were deleted.
     *
     * @return Submission[]
     */
    public function findHandedInAloneBy(Student $student): array
    {
        return $this->ofStudent($student)
            ->andWhere('SIZE(s.students) = 1')
            ->getQuery()
            ->getResult();
    }

    private function ofStudent(Student $student): QueryBuilder
    {
        // The UUID type is explicit: an entity parameter is not converted on every platform (SQLite stores UUIDs as binary).
        return $this->createQueryBuilder('s')
            ->innerJoin('s.students', 'groupMember', 'WITH', 'groupMember.id = :student')
            ->setParameter('student', $student->getId(), UuidType::NAME);
    }
}
