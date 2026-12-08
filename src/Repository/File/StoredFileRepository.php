<?php

namespace App\Repository\File;

use App\Entity\Ai\Question;
use App\Entity\Assessment\Submission;
use App\Entity\File\InboxFile;
use App\Entity\File\StoredFile;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<StoredFile>
 */
class StoredFileRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, StoredFile::class);
    }

    /**
     * Whether anything still links to the file. Every entity that links stored files is listed here:
     * add yours when you link files from somewhere new.
     */
    public function isUsed(StoredFile $file, ?InboxFile $except = null): bool
    {
        $em = $this->getEntityManager();
        foreach ([Submission::class, Question::class] as $class) {
            $count = $em->createQuery(\sprintf('SELECT COUNT(e.id) FROM %s e WHERE :file MEMBER OF e.files', $class))
                ->setParameter('file', $file)
                ->getSingleScalarResult();
            if ($count > 0) {
                return true;
            }
        }

        $inbox = $em->createQueryBuilder()
            ->select('COUNT(i.id)')
            ->from(InboxFile::class, 'i')
            ->where('i.storedFile = :file')
            ->setParameter('file', $file);
        if (null !== $except) {
            $inbox->andWhere('i != :except')->setParameter('except', $except);
        }

        return (int) $inbox->getQuery()->getSingleScalarResult() > 0;
    }
}
