<?php

namespace App\Form\File;

use App\File\Inbox;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Files, or ZIP archives of files, to put in the inbox.
 */
class InboxUploadType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('files', FileType::class, [
            'label' => 'inbox.files',
            'help' => 'inbox.files_help',
            'multiple' => true,
            'constraints' => [
                new Assert\Count(min: 1, minMessage: 'inbox.no_file'),
                new Assert\All([new Assert\File(maxSize: Inbox::MAX_ARCHIVE_SIZE)]),
            ],
        ]);
    }
}
