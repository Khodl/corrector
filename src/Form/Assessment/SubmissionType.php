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
        $isNew = null === $submission->getId();

        $builder
            ->add('student', EntityType::class, [
                'label' => 'submission.student',
                'class' => Student::class,
                // A new submission only offers the students who have not handed anything in for this test yet.
                'query_builder' => function (EntityRepository $r) use ($submission, $isNew) {
                    $qb = $r->createQueryBuilder('st')->orderBy('st.lastName', 'ASC')->addOrderBy('st.firstName', 'ASC');
                    if ($isNew && null !== $submission->getTest()?->getId()) {
                        $qb->andWhere('st.id NOT IN (SELECT IDENTITY(s.student) FROM '.Submission::class.' s WHERE s.test = :test)')
                            ->setParameter('test', $submission->getTest()->getId(), UuidType::NAME);
                    }

                    return $qb;
                },
                'choice_label' => fn (Student $s) => $s->getLastName().' '.$s->getFirstName(),
                'placeholder' => 'submission.student_placeholder',
                // The student of an existing submission does not change.
                'disabled' => !$isNew,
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
