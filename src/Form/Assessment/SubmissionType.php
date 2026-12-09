<?php

namespace App\Form\Assessment;

use App\Assessment\SubmissionFiles;
use App\File\FileStorage;
use App\Entity\Assessment\GradingSection;
use App\Entity\Assessment\Submission;
use App\Entity\School\Student;
use App\Enum\Assessment\SubmissionStatus;
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

class SubmissionType extends AbstractType
{
    public function __construct(private readonly SubmissionFiles $submissionFiles)
    {
    }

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
                'choice_attr' => fn (SubmissionStatus $s) => ['data-tone' => $s->tone()],
                'expanded' => true,
            ])
            ->add('content', TextareaType::class, ['label' => 'submission.content', 'required' => false, 'attr' => ['rows' => 12]])
            ->add('newFiles', FileType::class, [
                'label' => 'submission.add_files',
                'help' => 'submission.add_files_help',
                'help_translation_parameters' => ['%max%' => $submission->getMaxFiles()],
                'mapped' => false,
                'multiple' => true,
                'required' => false,
                'constraints' => [new Assert\All([new Assert\File(maxSize: FileStorage::MAX_SIZE)])],
            ])
            ->add('notes', TextareaType::class, [
                'label' => 'submission.notes',
                'help' => 'submission.notes_help',
                'required' => false,
                'attr' => ['rows' => 4],
            ]);

        // The teacher's private review, then the feedback for the student.
        $feedbackFields = [
            'reviewGood' => 'review_good', 'reviewBad' => 'review_bad', 'reviewMissing' => 'review_missing', 'reviewExtra' => 'review_extra',
            'feedbackIntro' => 'feedback_intro', 'feedbackGood' => 'feedback_good', 'feedbackBad' => 'feedback_bad',
            'feedbackMissing' => 'feedback_missing', 'feedbackExtra' => 'feedback_extra', 'feedbackOutro' => 'feedback_outro',
        ];
        foreach ($feedbackFields as $field => $label) {
            $builder->add($field, TextareaType::class, [
                'label' => 'submission.'.$label,
                'required' => false,
                'attr' => ['rows' => 3],
            ]);
        }

        // One field per section of the grading scale: empty = not scored yet.
        foreach ($submission->getTest()?->getGradingSections() ?? [] as $section) {
            $builder->add(self::scoreField($section), NumberType::class, [
                'label' => \sprintf($section->isOptional() ? '%s (+%s bonus)' : '%s (/%s)', $section->getTitle(), $section->getWeight()),
                'translation_domain' => false,
                'mapped' => false,
                'required' => false,
                'scale' => 2,
                'html5' => true,
                'data' => $submission->getPoints($section),
                // Checked by SectionScore (0 to the weight); the error shows at the top of the form, naming the section.
                'attr' => ['min' => 0, 'max' => $section->getWeight(), 'step' => 0.25],
            ]);
        }

        // The points and the new files go to the submission before validation (which checks the number of files).
        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event): void {
            /** @var Submission $submission */
            $submission = $event->getData();
            $filesField = $event->getForm()->get('newFiles');
            /** @var list<UploadedFile> $uploads */
            $uploads = array_filter((array) $filesField->getData(), fn ($u) => $u instanceof UploadedFile && $u->isValid());
            try {
                $this->submissionFiles->checkRoomFor($submission, \count($uploads));
                foreach ($uploads as $upload) {
                    $this->submissionFiles->attachUpload($submission, $upload);
                }
            } catch (\InvalidArgumentException $e) {
                $filesField->addError(new FormError($e->getMessage()));
            }
            foreach ($submission->getTest()?->getGradingSections() ?? [] as $section) {
                $field = $event->getForm()->get(self::scoreField($section));
                $points = $field->getData();
                $submission->setPoints($section, null === $points ? null : (float) $points);
            }
        }, 10);
    }

    public static function scoreField(GradingSection $section): string
    {
        return 'score_'.$section->getId();
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Submission::class]);
    }
}
