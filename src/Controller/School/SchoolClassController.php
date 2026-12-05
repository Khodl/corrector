<?php

namespace App\Controller\School;

use App\Entity\School\SchoolClass;
use App\Form\School\SchoolClassType;
use App\Repository\School\SchoolClassRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[Route('/classes')]
final class SchoolClassController extends AbstractController
{
    #[Route('', name: 'app_school_class_index', methods: ['GET'])]
    public function index(SchoolClassRepository $repository): Response
    {
        return $this->render('school/school_class/index.html.twig', [
            'school_classes' => $repository->findAllOrdered(),
        ]);
    }

    #[Route('/new', name: 'app_school_class_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $em): Response
    {
        $schoolClass = new SchoolClass();
        $form = $this->createForm(SchoolClassType::class, $schoolClass);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $em->persist($schoolClass);
            $em->flush();

            return $this->redirectToRoute('app_school_class_show', ['id' => $schoolClass->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('school/school_class/form.html.twig', ['school_class' => $schoolClass, 'form' => $form]);
    }

    #[Route('/{id}', name: 'app_school_class_show', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    public function show(SchoolClass $schoolClass): Response
    {
        return $this->render('school/school_class/show.html.twig', ['school_class' => $schoolClass]);
    }

    #[Route('/{id}/edit', name: 'app_school_class_edit', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    public function edit(Request $request, SchoolClass $schoolClass, EntityManagerInterface $em): Response
    {
        $form = $this->createForm(SchoolClassType::class, $schoolClass);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $em->flush();

            return $this->redirectToRoute('app_school_class_show', ['id' => $schoolClass->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('school/school_class/form.html.twig', ['school_class' => $schoolClass, 'form' => $form]);
    }

    #[Route('/{id}', name: 'app_school_class_delete', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    public function delete(Request $request, SchoolClass $schoolClass, EntityManagerInterface $em): Response
    {
        if ($this->isCsrfTokenValid('delete'.$schoolClass->getId(), $request->getPayload()->getString('_token'))) {
            $em->remove($schoolClass);
            $em->flush();
        }

        return $this->redirectToRoute('app_school_class_index', [], Response::HTTP_SEE_OTHER);
    }
}
