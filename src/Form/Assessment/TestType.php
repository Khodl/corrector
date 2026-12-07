<?php

namespace App\Form\Assessment;

use App\Entity\Assessment\GradingSection;
use App\Entity\Assessment\Test;
use App\Entity\Course\Lesson;
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;

class TestType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('title', TextType::class, ['label' => 'test.title_field'])
            ->add('instructions', TextareaType::class, [
                'label' => 'test.instructions',
                'help' => 'test.instructions_help',
                'required' => false,
                'attr' => ['rows' => 6],
            ])
            ->add('gradingInstructions', TextareaType::class, [
                'label' => 'test.grading_instructions',
                'help' => 'test.grading_instructions_help',
                'required' => false,
                'attr' => ['rows' => 6],
            ])
            ->add('maxFiles', IntegerType::class, [
                'label' => 'test.max_files',
                'help' => 'test.max_files_help',
                'attr' => ['min' => 1, 'max' => 20],
            ])
            ->add('gradingSections', CollectionType::class, [
                'label' => 'test.grading_scale',
                'entry_type' => GradingSectionType::class,
                'entry_options' => ['label' => false],
                'allow_add' => true,
                'allow_delete' => true,
                'by_reference' => false,
                'prototype' => true,
                'required' => false,
            ])
            ->add('lessons', EntityType::class, [
                'label' => 'test.lessons',
                'class' => Lesson::class,
                'query_builder' => fn (EntityRepository $r) => $r->createQueryBuilder('l')
                    ->join('l.course', 'c')->addSelect('c')
                    ->orderBy('c.title', 'ASC')
                    ->addOrderBy('l.position', 'ASC'),
                'choice_label' => fn (Lesson $l) => $l->getPosition().'. '.$l->getTitle(),
                'group_by' => fn (Lesson $l) => $l->getCourse()?->getTitle(),
                'multiple' => true,
                'expanded' => true,
                'required' => false,
            ]);

        // The sections are numbered in the order of the form, before validation.
        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event): void {
            $position = 0;
            foreach ($event->getForm()->get('gradingSections') as $child) {
                $section = $child->getData();
                if ($section instanceof GradingSection) {
                    $section->setPosition(++$position);
                }
            }
        }, 10);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Test::class]);
    }
}
