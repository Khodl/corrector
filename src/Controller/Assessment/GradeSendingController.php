<?php

namespace App\Controller\Assessment;

use App\Assessment\GradeScale;
use App\Entity\Assessment\Submission;
use App\Entity\Assessment\Test;
use App\Enum\Assessment\SubmissionStatus;
use App\Enum\School\Language;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Sending the grades to the school, one submission at a time: the teacher copies the grade and the feedback
 * into the school's system, then marks it as sent ("submitted") and gets the next one.
 */
final class GradeSendingController extends AbstractController
{
    /** The feedback parts that get a title in the text to send (the intro and the outro need none). */
    private const TITLED_PARTS = ['good', 'bad', 'missing', 'extra'];

    public function __construct(
        private readonly GradeScale $gradeScale,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /** One submission to send (the first one when none is given), with its place in the list. */
    #[Route('/tests/{id}/send/{submissionId}', name: 'app_grade_send', requirements: ['id' => Requirement::UUID, 'submissionId' => Requirement::UUID], defaults: ['submissionId' => null], methods: ['GET'])]
    public function show(Request $request, Test $test, ?string $submissionId): Response
    {
        $toSend = $test->getSubmissionsToSend();
        if ([] === $toSend) {
            $this->addFlash('success', 'grade_sending.nothing_to_send');

            return $this->redirectToRoute('app_test_show', ['id' => $test->getId()]);
        }

        $index = 0;
        foreach ($toSend as $i => $submission) {
            if ((string) $submission->getId() === $submissionId) {
                $index = $i;
            }
        }
        $submission = $toSend[$index];

        // The titles of the feedback are in the class' language (the app's language when it is unknown).
        $language = $submission->getClassLanguage();
        $locale = $language?->value ?? $request->getLocale();
        $titles = [];
        foreach (self::TITLED_PARTS as $part) {
            $titles[$part] = $this->translator->trans('grade_sending.feedback_titles.'.$part, [], null, $locale);
        }

        return $this->render('assessment/grade_sending/show.html.twig', [
            'test' => $test,
            'submission' => $submission,
            'grade' => $this->gradeScale->gradeOf($submission),
            'feedback_text' => $submission->getFeedbackText($titles),
            'feedback_language' => $language ?? Language::tryFrom($locale),
            'position' => $index + 1,
            'count' => \count($toSend),
            // Skipping goes round: after the last one comes the first.
            'next' => \count($toSend) > 1 ? $toSend[($index + 1) % \count($toSend)] : null,
        ]);
    }

    /** Marks the grade as sent, then shows the next one still to send (or the test when all are sent). */
    #[Route('/submissions/{id}/send', name: 'app_grade_send_mark', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    public function markSent(Request $request, Submission $submission, EntityManagerInterface $em): Response
    {
        $test = $submission->getTest();
        if (!$this->isCsrfTokenValid('send'.$submission->getId(), $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }
        // Only a graded submission with a grade can be sent (it may have changed since the page was shown).
        if (!$submission->isGraded() || null === $this->gradeScale->gradeOf($submission)) {
            $this->addFlash('warning', 'grade_sending.not_sendable');

            return $this->redirectToRoute('app_grade_send', ['id' => $test->getId()], Response::HTTP_SEE_OTHER);
        }

        // The next one is the one after it in the list, before it leaves the list.
        $toSend = $test->getSubmissionsToSend();
        $index = (int) array_search($submission, $toSend, true);
        $next = $toSend[$index + 1] ?? $toSend[0];

        $submission->setStatus(SubmissionStatus::Submitted);
        $em->flush();

        if ($next === $submission) {
            $this->addFlash('success', 'grade_sending.all_sent');

            return $this->redirectToRoute('app_test_show', ['id' => $test->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->redirectToRoute('app_grade_send', ['id' => $test->getId(), 'submissionId' => $next->getId()], Response::HTTP_SEE_OTHER);
    }
}
