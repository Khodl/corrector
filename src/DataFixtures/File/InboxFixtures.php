<?php

namespace App\DataFixtures\File;

use App\DataFixtures\SeededFaker;
use App\File\Inbox;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;

/**
 * Files waiting in the inbox (Faker, seeded): loose files without origin, and the content of a ZIP archive laid out
 * like a learning-platform download (one folder per student, accents in names), with system files that are left out.
 */
class InboxFixtures extends Fixture
{
    /** 1×1 PNG: the photo of a paper copy. */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

    public function __construct(private readonly Inbox $inbox)
    {
    }

    public function load(ObjectManager $manager): void
    {
        $fr = SeededFaker::create('fr_FR', 4000);
        $en = SeededFaker::create('en_GB', 4100);

        // Loose files, no origin.
        $this->inbox->addContent("Nom : {$fr->lastName()} {$fr->firstName()}\n\n".$fr->paragraph(5), 'copie '.$fr->lastName().'.txt');
        $this->inbox->addContent(base64_decode(self::PNG), 'photo-copie-papier.png');
        $this->inbox->addContent("# Answers — {$en->name()}\n\n".$en->paragraph(4), 'answers.md');

        // An archive, one folder per student, as learning platforms export them.
        $path = tempnam(sys_get_temp_dir(), 'inbox-fixture');
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::OVERWRITE);
        foreach ([[$fr, 101], [$fr, 102], [$en, 103]] as [$faker, $id]) {
            $folder = \sprintf('%s %s_%d_assignsubmission_file_', $faker->lastName(), $faker->firstName(), $id);
            $zip->addFromString($folder.'/index.php', "<?php\n// ".$faker->sentence()."\necho 'Bonjour, élève n°{$id}';\n");
        }
        $zip->addFromString('Müller Zoé_104_assignsubmission_file_/réponses.sql', "SELECT titre FROM livre WHERE année > 2000;\n");
        $zip->addEmptyDir('Vide_105_assignsubmission_file_');
        $zip->addFromString('__MACOSX/._index.php', 'junk');
        $zip->addFromString('.DS_Store', 'junk');
        $zip->close();
        $this->inbox->addArchive($path, 'rendus-tp3-boucles.zip');
        unlink($path);
    }
}
