<?php

namespace App\Controller\File;

use App\Entity\File\InboxFile;
use App\File\FileContentMissingException;
use App\File\FileResponse;
use App\File\Inbox;
use App\File\InboxImport;
use App\Form\File\InboxUploadType;
use App\Repository\File\InboxFileRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The inbox: drop files or ZIP archives here, then let Claude attach them to submissions (MCP).
 */
#[Route('/inbox')]
final class InboxController extends AbstractController
{
    public function __construct(private readonly Inbox $inbox)
    {
    }

    #[Route('', name: 'app_inbox', methods: ['GET', 'POST'])]
    public function index(Request $request, InboxFileRepository $repository, TranslatorInterface $translator): Response
    {
        $form = $this->createForm(InboxUploadType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $import = new InboxImport();
            /** @var UploadedFile $upload */
            foreach ($form->get('files')->getData() as $upload) {
                $import->merge($this->inbox->addUpload($upload));
            }
            if ([] !== $import->added) {
                $this->addFlash('success', $translator->trans('inbox.added', ['%count%' => \count($import->added)]));
            }
            foreach ($import->skipped as $reason) {
                $this->addFlash('warning', $translator->trans('inbox.skipped', ['%reason%' => $reason]));
            }

            return $this->redirectToRoute('app_inbox', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('file/inbox/index.html.twig', [
            'files' => $repository->findAllOrdered(),
            'form' => $form,
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    #[Route('/{id}', name: 'app_inbox_file', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    public function show(InboxFile $file): Response
    {
        try {
            $content = $this->inbox->read($file);
        } catch (FileContentMissingException $e) {
            throw $this->createNotFoundException($e->getMessage(), $e);
        }

        return FileResponse::create($file->getStoredFile(), $content, $file->getFileName());
    }

    #[Route('/{id}/discard', name: 'app_inbox_discard', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    public function discard(Request $request, InboxFile $file): Response
    {
        if ($this->isCsrfTokenValid('discard'.$file->getId(), $request->getPayload()->getString('_token'))) {
            $this->inbox->discard($file);
        }

        return $this->redirectToRoute('app_inbox', [], Response::HTTP_SEE_OTHER);
    }
}
