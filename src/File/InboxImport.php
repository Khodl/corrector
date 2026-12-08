<?php

namespace App\File;

use App\Entity\File\InboxFile;

/**
 * What an upload put in the inbox, and what it left out (and why).
 */
final class InboxImport
{
    /** @var list<InboxFile> */
    public array $added = [];

    /** @var list<string> e.g. 'rendus.zip › notes.docx: larger than 10 MB' */
    public array $skipped = [];

    public function merge(self $other): self
    {
        array_push($this->added, ...$other->added);
        array_push($this->skipped, ...$other->skipped);

        return $this;
    }
}
