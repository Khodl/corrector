<?php

namespace App\School;

use App\Entity\Assessment\Submission;
use App\Entity\School\Student;
use App\Repository\Assessment\SubmissionRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Deletes a student with the submissions they handed in alone.
 * Group submissions are kept for the other members, without this student.
 */
final class StudentRemover
{
    public function __construct(private readonly ManagerRegistry $registry)
    {
    }

    /**
     * @return int Number of submissions deleted with the student
     */
    public function remove(Student $student): int
    {
        // Resolved at call time: the MCP server may have reset the entity manager since this service was built.
        /** @var EntityManagerInterface $em */
        $em = $this->registry->getManagerForClass(Student::class);
        /** @var SubmissionRepository $submissions */
        $submissions = $em->getRepository(Submission::class);

        $alone = $submissions->findHandedInAloneBy($student);
        foreach ($alone as $submission) {
            $submission->getTest()?->removeSubmission($submission);
            $em->remove($submission);
        }
        // The links to group submissions go with the student (ON DELETE CASCADE on the join table).
        $em->remove($student);
        $em->flush();

        return \count($alone);
    }
}
