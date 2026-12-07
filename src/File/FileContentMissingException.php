<?php

namespace App\File;

use App\Entity\File\StoredFile;

/**
 * The file is known but its bytes are not in the database (lost before files moved there): store it again to restore them.
 */
final class FileContentMissingException extends \RuntimeException
{
    public function __construct(public readonly StoredFile $storedFile)
    {
        parent::__construct(\sprintf('The content of "%s" is missing: upload the file again to restore it.', $storedFile->getOriginalName()));
    }
}
