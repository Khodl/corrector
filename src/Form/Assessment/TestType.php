<?php

namespace App\Form\Assessment;

use App\Entity\Assessment\Test;
use App\Entity\Course\Lesson;
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class TestType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('title', TextType::class, ['label' => 'test.title_field'])
            ->add('description', TextareaType::class, ['label' => 'test.description', 'required' => false, 'attr' => ['rows' => 6]])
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
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Test::class]);
    }
}
