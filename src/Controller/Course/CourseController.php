<?php

namespace App\Controller\Course;

use App\Entity\Course\Course;
use App\Form\Course\CourseType;
use App\Repository\Course\CourseRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[Route('/courses')]
final class CourseController extends AbstractController
{
    #[Route('', name: 'app_course_index', methods: ['GET'])]
    public function index(CourseRepository $repository): Response
    {
        return $this->render('course/course/index.html.twig', [
            'courses' => $repository->findAllOrdered(),
        ]);
    }

    #[Route('/new', name: 'app_course_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $em): Response
    {
        $course = new Course();
        $form = $this->createForm(CourseType::class, $course);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $em->persist($course);
            $em->flush();

            return $this->redirectToRoute('app_course_show', ['id' => $course->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('course/course/form.html.twig', ['course' => $course, 'form' => $form]);
    }

    #[Route('/{id}', name: 'app_course_show', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    public function show(Course $course): Response
    {
        return $this->render('course/course/show.html.twig', ['course' => $course]);
    }

    #[Route('/{id}/edit', name: 'app_course_edit', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    public function edit(Request $request, Course $course, EntityManagerInterface $em): Response
    {
        $form = $this->createForm(CourseType::class, $course);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $em->flush();

            return $this->redirectToRoute('app_course_show', ['id' => $course->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('course/course/form.html.twig', ['course' => $course, 'form' => $form]);
    }

    #[Route('/{id}', name: 'app_course_delete', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    public function delete(Request $request, Course $course, EntityManagerInterface $em): Response
    {
        if (!$this->isCsrfTokenValid('delete'.$course->getId(), $request->getPayload()->getString('_token'))) {
            return $this->redirectToRoute('app_course_index', [], Response::HTTP_SEE_OTHER);
        }

        // Classes must always have a course: refuse rather than orphan them.
        if (!$course->getSchoolClasses()->isEmpty()) {
            $this->addFlash('error', 'course.delete_has_classes');

            return $this->redirectToRoute('app_course_show', ['id' => $course->getId()], Response::HTTP_SEE_OTHER);
        }

        $em->remove($course);
        $em->flush();

        return $this->redirectToRoute('app_course_index', [], Response::HTTP_SEE_OTHER);
    }
}
