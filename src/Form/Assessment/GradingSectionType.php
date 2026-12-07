<?php

namespace App\Form\Assessment;

use App\Entity\Assessment\GradingSection;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/** One line of the grading scale: the section and the points it is worth. */
class GradingSectionType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('title', TextType::class, ['label' => 'grading_section.title'])
            ->add('weight', NumberType::class, [
                'label' => 'grading_section.weight',
                'scale' => 2,
                'html5' => true,
                'attr' => ['min' => 0.25, 'step' => 0.25],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => GradingSection::class]);
    }
}
