<?php

namespace App\Form\Course;

use App\Entity\Course\Lesson;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class LessonType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('title', TextType::class, ['label' => 'lesson.title_field'])
            ->add('position', IntegerType::class, ['label' => 'lesson.position', 'attr' => ['min' => 1]])
            ->add('content', TextareaType::class, ['label' => 'lesson.content', 'required' => false, 'attr' => ['rows' => 12]]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Lesson::class]);
    }
}
