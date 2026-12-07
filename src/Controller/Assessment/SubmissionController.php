<?php

namespace App\Controller\Assessment;

use App\Assessment\SubmissionFiles;
use App\Entity\Assessment\Submission;
use App\Entity\Assessment\Test;
use App\Form\Assessment\SubmissionType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

final class SubmissionController extends AbstractController
{
    public function __construct(private readonly SubmissionFiles $files)
    {
    }

    #[Route('/tests/{id}/submissions/new', name: 'app_submission_new', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    public function new(Request $request, Test $test, EntityManagerInterface $em): Response
    {
        $submission = (new Submission())->setTest($test);
        $form = $this->createForm(SubmissionType::class, $submission);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $test->addSubmission($submission);
            $em->persist($submission);
            $this->attachUploads($form, $submission);
            $em->flush();

            return $this->redirectToRoute('app_test_show', ['id' => $test->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('assessment/submission/form.html.twig', ['test' => $test, 'submission' => $submission, 'form' => $form]);
    }

    #[Route('/submissions/{id}/edit', name: 'app_submission_edit', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    public function edit(Request $request, Submission $submission, EntityManagerInterface $em): Response
    {
        $form = $this->createForm(SubmissionType::class, $submission);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->attachUploads($form, $submission);
            $em->flush();

            return $this->redirectToRoute('app_test_show', ['id' => $submission->getTest()->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('assessment/submission/form.html.twig', ['test' => $submission->getTest(), 'submission' => $submission, 'form' => $form]);
    }

    #[Route('/submissions/{id}', name: 'app_submission_delete', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    public function delete(Request $request, Submission $submission, EntityManagerInterface $em): Response
    {
        $test = $submission->getTest();

        if ($this->isCsrfTokenValid('delete'.$submission->getId(), $request->getPayload()->getString('_token'))) {
            $test->removeSubmission($submission);
            $em->remove($submission);
            $em->flush();
        }

        return $this->redirectToRoute('app_test_show', ['id' => $test->getId()], Response::HTTP_SEE_OTHER);
    }

    #[Route('/submissions/{id}/files/{fileId}', name: 'app_submission_file', requirements: ['id' => Requirement::UUID, 'fileId' => Requirement::UUID], methods: ['GET'])]
    public function downloadFile(Submission $submission, string $fileId): Response
    {
        $file = $submission->findFile($fileId) ?? throw $this->createNotFoundException();
        $path = $this->files->localPath($file);
        if (!is_file($path)) {
            throw $this->createNotFoundException(\sprintf('The content of "%s" is missing from the file store.', $file->getOriginalName()));
        }

        $response = new BinaryFileResponse($path);
        $response->headers->set('Content-Type', (string) $file->getMimeType());
        // Inline for PDFs and images (read in the browser), attachment otherwise; never run as HTML.
        $inline = 'application/pdf' === $file->getMimeType() || \in_array($file->getMimeType(), ['image/png', 'image/jpeg', 'image/gif', 'image/webp'], true);
        $response->setContentDisposition($inline ? ResponseHeaderBag::DISPOSITION_INLINE : ResponseHeaderBag::DISPOSITION_ATTACHMENT, (string) $file->getOriginalName(), 'file');
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }

    #[Route('/submissions/{id}/files/{fileId}/remove', name: 'app_submission_file_remove', requirements: ['id' => Requirement::UUID, 'fileId' => Requirement::UUID], methods: ['POST'])]
    public function removeFile(Request $request, Submission $submission, string $fileId, EntityManagerInterface $em): Response
    {
        $file = $submission->findFile($fileId) ?? throw $this->createNotFoundException();
        if ($this->isCsrfTokenValid('remove-file'.$fileId, $request->getPayload()->getString('_token'))) {
            $submission->removeFile($file);
            $em->flush();
        }

        return $this->redirectToRoute('app_submission_edit', ['id' => $submission->getId()], Response::HTTP_SEE_OTHER);
    }

    private function attachUploads(FormInterface $form, Submission $submission): void
    {
        /** @var list<UploadedFile> $uploads */
        $uploads = $form->get('newFiles')->getData() ?? [];
        foreach ($uploads as $upload) {
            $this->files->attachUpload($submission, $upload);
        }
    }
}
