<?php

namespace App\Repository\File;

use App\Entity\File\InboxFile;
use App\Entity\File\StoredFile;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<InboxFile>
 */
class InboxFileRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, InboxFile::class);
    }

    /**
     * Oldest first, with their stored file.
     *
     * @return list<InboxFile>
     */
    public function findAllOrdered(): array
    {
        return $this->createQueryBuilder('i')
            ->addSelect('f')
            ->join('i.storedFile', 'f')
            ->orderBy('i.createdAt', 'ASC')
            ->addOrderBy('i.fileName', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findOneByStoredFile(StoredFile $file): ?InboxFile
    {
        return $this->findOneBy(['storedFile' => $file]);
    }
}
