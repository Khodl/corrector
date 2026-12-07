<?php

namespace App\Form\Assessment;

use App\Entity\Assessment\Submission;
use App\Entity\School\Student;
use App\Enum\Assessment\SubmissionStatus;
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class SubmissionType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var Submission $submission */
        $submission = $builder->getData();

        $builder
            ->add('students', EntityType::class, [
                'label' => 'submission.students',
                'help' => 'submission.students_help',
                'class' => Student::class,
                // Only the students who have not handed anything else in for this test (alone or in another group).
                'query_builder' => function (EntityRepository $r) use ($submission) {
                    $qb = $r->createQueryBuilder('st')->orderBy('st.lastName', 'ASC')->addOrderBy('st.firstName', 'ASC');
                    if (null !== $submission->getTest()?->getId()) {
                        $taken = 'SELECT groupMember.id FROM '.Submission::class.' other JOIN other.students groupMember WHERE other.test = :test';
                        if (null !== $submission->getId()) {
                            $taken .= ' AND other.id <> :current';
                            $qb->setParameter('current', $submission->getId(), UuidType::NAME);
                        }
                        $qb->andWhere('st.id NOT IN ('.$taken.')')
                            ->setParameter('test', $submission->getTest()->getId(), UuidType::NAME);
                    }

                    return $qb;
                },
                'choice_label' => fn (Student $s) => $s->getLastName().' '.$s->getFirstName(),
                'multiple' => true,
                'expanded' => true,
            ])
            ->add('status', EnumType::class, [
                'label' => 'submission.status_field',
                'class' => SubmissionStatus::class,
                'choice_label' => fn (SubmissionStatus $s) => $s->label(),
                'expanded' => true,
            ])
            ->add('content', TextareaType::class, ['label' => 'submission.content', 'required' => false, 'attr' => ['rows' => 12]]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Submission::class]);
    }
}
