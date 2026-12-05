<?php

namespace App\Controller\Course;

use App\Entity\Course\Course;
use App\Entity\Course\Lesson;
use App\Form\Course\LessonType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

final class LessonController extends AbstractController
{
    #[Route('/courses/{id}/lessons/new', name: 'app_lesson_new', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    public function new(Request $request, Course $course, EntityManagerInterface $em): Response
    {
        $lesson = (new Lesson())->setPosition($course->getNextLessonPosition());
        $form = $this->createForm(LessonType::class, $lesson);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $course->addLesson($lesson);
            $em->persist($lesson);
            $em->flush();

            return $this->redirectToRoute('app_course_show', ['id' => $course->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('course/lesson/form.html.twig', ['course' => $course, 'lesson' => $lesson, 'form' => $form]);
    }

    #[Route('/lessons/{id}', name: 'app_lesson_show', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    public function show(Lesson $lesson): Response
    {
        return $this->render('course/lesson/show.html.twig', ['lesson' => $lesson]);
    }

    #[Route('/lessons/{id}/edit', name: 'app_lesson_edit', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    public function edit(Request $request, Lesson $lesson, EntityManagerInterface $em): Response
    {
        $form = $this->createForm(LessonType::class, $lesson);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $em->flush();

            return $this->redirectToRoute('app_lesson_show', ['id' => $lesson->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('course/lesson/form.html.twig', ['course' => $lesson->getCourse(), 'lesson' => $lesson, 'form' => $form]);
    }

    #[Route('/lessons/{id}', name: 'app_lesson_delete', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    public function delete(Request $request, Lesson $lesson, EntityManagerInterface $em): Response
    {
        $course = $lesson->getCourse();

        if ($this->isCsrfTokenValid('delete'.$lesson->getId(), $request->getPayload()->getString('_token'))) {
            $em->remove($lesson);
            $em->flush();
        }

        return $this->redirectToRoute('app_course_show', ['id' => $course->getId()], Response::HTTP_SEE_OTHER);
    }
}
