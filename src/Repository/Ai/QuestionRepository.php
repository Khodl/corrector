<?php

namespace App\Repository\Ai;

use App\Entity\Ai\Question;
use App\Enum\Ai\QuestionStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Question>
 */
class QuestionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Question::class);
    }

    /**
     * The latest successful answer to an identical question, to avoid paying for it twice.
     */
    public function findLatestSucceededByFingerprint(string $fingerprint): ?Question
    {
        return $this->createQueryBuilder('q')
            ->andWhere('q.fingerprint = :fingerprint')
            ->andWhere('q.status = :status')
            ->setParameter('fingerprint', $fingerprint)
            ->setParameter('status', QuestionStatus::Succeeded)
            ->orderBy('q.completedAt', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
