<?php

namespace App\Form\School;

use App\Entity\Course\Course;
use App\Entity\School\SchoolClass;
use App\Entity\School\Student;
use App\Enum\School\Language;
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class SchoolClassType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, ['label' => 'school_class.name'])
            ->add('language', EnumType::class, [
                'label' => 'school_class.language',
                'class' => Language::class,
                'choice_label' => fn (Language $l) => $l->label(),
                'placeholder' => 'school_class.language_placeholder',
            ])
            ->add('courses', EntityType::class, [
                'label' => 'school_class.courses',
                'class' => Course::class,
                'query_builder' => fn (EntityRepository $r) => $r->createQueryBuilder('c')->orderBy('c.title', 'ASC'),
                'choice_label' => 'title',
                'multiple' => true,
                'expanded' => true,
                'required' => false,
                'by_reference' => false,
            ])
            ->add('students', EntityType::class, [
                'label' => 'school_class.students',
                'class' => Student::class,
                'query_builder' => fn (EntityRepository $r) => $r->createQueryBuilder('s')->orderBy('s.lastName', 'ASC')->addOrderBy('s.firstName', 'ASC'),
                'choice_label' => fn (Student $s) => $s->getLastName().' '.$s->getFirstName(),
                'multiple' => true,
                'expanded' => true,
                'required' => false,
                // Inverse side of the relation: force use of add/removeStudent()
                'by_reference' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => SchoolClass::class]);
    }
}
