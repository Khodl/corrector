<?php

namespace App\Controller\Assessment;

use App\Entity\Assessment\Test;
use App\Form\Assessment\TestType;
use App\Repository\Assessment\TestRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[Route('/tests')]
final class TestController extends AbstractController
{
    #[Route('', name: 'app_test_index', methods: ['GET'])]
    public function index(TestRepository $repository): Response
    {
        return $this->render('assessment/test/index.html.twig', [
            'tests' => $repository->findAllOrdered(),
        ]);
    }

    #[Route('/new', name: 'app_test_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $em): Response
    {
        $test = new Test();
        $form = $this->createForm(TestType::class, $test);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $em->persist($test);
            $em->flush();

            return $this->redirectToRoute('app_test_show', ['id' => $test->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('assessment/test/form.html.twig', ['test' => $test, 'form' => $form]);
    }

    #[Route('/{id}', name: 'app_test_show', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    public function show(Test $test): Response
    {
        return $this->render('assessment/test/show.html.twig', ['test' => $test]);
    }

    #[Route('/{id}/edit', name: 'app_test_edit', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    public function edit(Request $request, Test $test, EntityManagerInterface $em): Response
    {
        $form = $this->createForm(TestType::class, $test);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $em->flush();

            return $this->redirectToRoute('app_test_show', ['id' => $test->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('assessment/test/form.html.twig', ['test' => $test, 'form' => $form]);
    }

    #[Route('/{id}', name: 'app_test_delete', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    public function delete(Request $request, Test $test, EntityManagerInterface $em): Response
    {
        if ($this->isCsrfTokenValid('delete'.$test->getId(), $request->getPayload()->getString('_token'))) {
            $em->remove($test);
            $em->flush();
        }

        return $this->redirectToRoute('app_test_index', [], Response::HTTP_SEE_OTHER);
    }
}
