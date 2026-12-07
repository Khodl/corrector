<?php

namespace App\DataFixtures\Ai;

use App\Ai\AiAnswer;
use App\Ai\Anthropic\AnthropicPricing;
use App\Ai\Anthropic\AnthropicProvider;
use App\File\FileStorage;
use App\DataFixtures\Course\CourseFixtures;
use App\DataFixtures\SeededFaker;
use App\Entity\Ai\Question;
use App\Entity\Ai\RemoteFile;
use App\Entity\File\StoredFile;
use App\Entity\Course\Course;
use App\Enum\Ai\QuestionStatus;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;
use Faker\Generator;

/**
 * Files stored in the database, their copies on the provider, and questions in every status
 * (Faker, seeded). No external call is made: answers are written as a provider would return them.
 */
class AiFixtures extends Fixture implements DependentFixtureInterface
{
    private const MODEL = 'claude-opus-5-5';

    /** 1×1 transparent PNG. */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

    public function __construct(private readonly FileStorage $fileStorage)
    {
    }

    public function load(ObjectManager $manager): void
    {
        $fr = SeededFaker::create('fr_FR', 3000);
        $en = SeededFaker::create('en_GB', 3100);

        $course = $this->getReference(CourseFixtures::courseReference(0), Course::class);

        // --- Files -------------------------------------------------------------------------
        $instructions = $this->fileStorage->storeContent(
            "# Consigne du TP n°3 — Les tableaux en PHP\n\n".$fr->realText(600)."\n\n- Barème : 20 points\n- Durée : 2 h\n",
            'consigne-tp3-tableaux.md',
        );
        $studentWork = $this->fileStorage->storeContent(
            "Élève : ".$fr->name()."\n\n<?php\n\$notes = [12, 15.5, 9];\necho array_sum(\$notes) / count(\$notes);\n\n".$fr->realText(400),
            'copie-élève-tp3.txt',
        );
        $grades = $this->fileStorage->storeContent(
            "last_name;first_name;grade\n".implode("\n", array_map(
                static fn () => \sprintf('%s;%s;%.1f', $en->lastName(), $en->firstName(), $en->randomFloat(1, 4, 20)),
                range(1, 8),
            ))."\n",
            'midterm-grades.csv',
        );
        $diagram = $this->fileStorage->storeContent((string) base64_decode(self::PNG, true), 'schéma-réseau.png');
        $this->fileStorage->storeContent($en->realText(300), 'never-sent.txt'); // Edge case: never uploaded.
        // Edge case: a file whose bytes were lost before files moved to the database (no content).
        $manager->persist((new StoredFile())
            ->setOriginalName('copie-perdue — lost.pdf')
            ->setMimeType('application/pdf')
            ->setSize(48213)
            ->setSha256(hash('sha256', 'contenu perdu / lost content')));

        $now = new \DateTimeImmutable('2026-12-01 09:00:00');
        // Expired copy + current copy, a copy kept until deleted, and a deleted copy.
        $this->addRemoteFile($instructions, $now->modify('-40 days'), $now->modify('-10 days'));
        $this->addRemoteFile($instructions, $now->modify('-1 day'), $now->modify('+29 days'));
        $this->addRemoteFile($studentWork, $now->modify('-1 day'), null);
        $this->addRemoteFile($grades, $now->modify('-3 days'), $now->modify('+27 days'));
        $this->addRemoteFile($diagram, $now->modify('-20 days'), null)->setDeletedAt($now->modify('-2 days'));

        // --- Questions ---------------------------------------------------------------------
        $gradingSchema = [
            'type' => 'object',
            'properties' => [
                'note' => ['type' => 'number', 'description' => 'Note sur 20'],
                'appréciation' => ['type' => 'string'],
                'critères' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => ['nom' => ['type' => 'string'], 'points' => ['type' => 'number']],
                        'required' => ['nom', 'points'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            'required' => ['note', 'appréciation', 'critères'],
            'additionalProperties' => false,
        ];

        // 1. Grading in French: files + structured input + structured output.
        $grading = $this->question(self::MODEL, 'Corrige la copie selon la consigne et le barème fourni.')
            ->setSystemPrompt('Tu es correcteur pour le cours « '.$course->getTitle().' ». Réponds en français.')
            ->setInputData(['cours' => $course->getTitle(), 'barème' => ['syntaxe' => 6, 'logique' => 10, 'présentation' => 4]])
            ->setOutputSchema($gradingSchema)
            ->setEffort('high')
            ->addFile($instructions)
            ->addFile($studentWork);
        $this->answer($grading, $fr, $now, json_encode([
            'note' => 14.5,
            'appréciation' => 'Bon travail, mais la moyenne n’est pas arrondie. '.$fr->realText(120),
            'critères' => [['nom' => 'syntaxe', 'points' => 5], ['nom' => 'logique', 'points' => 7.5], ['nom' => 'présentation', 'points' => 2]],
        ], \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR), 'end_turn');

        // 2. English free-text answer about a CSV file, answered by the fallback model.
        $summary = $this->question(self::MODEL, 'Summarise the class results and point out students who need support.')
            ->setSystemPrompt('You are a teaching assistant. Be concise.')
            ->addFile($grades);
        $this->answer($summary, $en, $now->modify('+1 hour'), $en->realText(500), 'end_turn', 'claude-opus-4-8');

        // 3. Refused by the provider.
        $refused = $this->question(self::MODEL, 'Décris le schéma réseau joint.')->addFile($diagram);
        $this->answer($refused, $fr, $now->modify('+2 hours'), null, 'refusal');

        // 4. Structured output cut short by max_tokens: recorded as failed, raw answer kept.
        $truncated = $this->question('claude-sonnet-5-5', 'List every lesson of the course with a one-line summary.')
            ->setInputData(['lessons' => array_map(static fn ($lesson) => $lesson->getTitle(), $course->getLessons()->toArray())])
            ->setOutputSchema(['type' => 'object', 'properties' => ['lessons' => ['type' => 'array', 'items' => ['type' => 'string']]], 'required' => ['lessons'], 'additionalProperties' => false])
            ->setMaxTokens(64);
        $this->answer($truncated, $en, $now->modify('+3 hours'), '{"lessons": ["Introduction', 'max_tokens');

        // 5. Provider error after two attempts (rate limited), no answer stored.
        $failed = $this->question(self::MODEL, 'Propose trois exercices sur les boucles « for » et « foreach ».');
        $failed->markRunning($now->modify('+4 hours'));
        $failed->markRunning($now->modify('+4 hours 1 minute'));
        $failed->markFailed('Anthropic message request failed: Rate limited (rate_limit_error)', $now->modify('+4 hours 1 minute 3 seconds'));

        // 6. Waiting for the worker: no system prompt, no data, no files.
        $pending = $this->question(self::MODEL, 'What is the difference between == and === in PHP?');

        foreach ([$grading, $summary, $refused, $truncated, $failed, $pending] as $question) {
            $manager->persist($question->refreshFingerprint());
        }
        $manager->flush();
    }

    public function getDependencies(): array
    {
        return [CourseFixtures::class];
    }

    private function question(string $model, string $prompt): Question
    {
        return (new Question())
            ->setProvider(AnthropicProvider::NAME)
            ->setModel($model)
            ->setPrompt($prompt);
    }

    private function addRemoteFile(StoredFile $file, \DateTimeImmutable $uploadedAt, ?\DateTimeImmutable $expiresAt): RemoteFile
    {
        $remoteId = 'file_011C'.substr(hash('sha256', $file->getSha256().$uploadedAt->format('c')), 0, 20);
        $remoteFile = (new RemoteFile())
            ->setProvider(AnthropicProvider::NAME)
            ->setRemoteId($remoteId)
            ->setExpiresAt($expiresAt)
            ->setCreatedAt($uploadedAt)
            ->setUpdatedAt($uploadedAt)
            ->setRawResponse([
                'id' => $remoteId,
                'type' => 'file',
                'filename' => $file->getOriginalName(),
                'mime_type' => AnthropicProvider::uploadContentType((string) $file->getMimeType()),
                'size_bytes' => $file->getSize(),
                'created_at' => $uploadedAt->format(\DATE_ATOM),
                'expires_at' => $expiresAt?->format(\DATE_ATOM),
            ]);
        $file->addRemoteFile($remoteFile);

        return $remoteFile;
    }

    private function answer(Question $question, Generator $faker, \DateTimeImmutable $startedAt, ?string $text, string $stopReason, ?string $answeredBy = null): void
    {
        $model = $answeredBy ?? (string) $question->getModel();
        $input = $faker->numberBetween(800, 12000);
        $output = null === $text ? 0 : $faker->numberBetween(50, 1500);
        $cacheRead = $faker->optional(0.5, 0)->numberBetween(1000, 5000);
        $requestId = 'req_011C'.$faker->regexify('[A-Za-z0-9]{20}');

        $question->markRunning($startedAt);
        $question->recordAnswer(new AiAnswer(
            model: $model,
            text: $text,
            structuredOutput: null !== $text && null !== $question->getOutputSchema() ? json_decode($text, true) : null,
            stopReason: $stopReason,
            refused: 'refusal' === $stopReason,
            inputTokens: $input,
            outputTokens: $output,
            cacheReadInputTokens: $cacheRead,
            cacheCreationInputTokens: 0,
            costUsd: AnthropicPricing::cost($model, $input, $output, $cacheRead),
            requestId: $requestId,
            rawRequest: ['model' => $question->getModel(), 'max_tokens' => $question->getMaxTokens(), 'fallbacks' => 'default'],
            rawResponse: [
                'id' => 'msg_011C'.$faker->regexify('[A-Za-z0-9]{20}'),
                'type' => 'message',
                'role' => 'assistant',
                'model' => $model,
                'content' => null === $text ? [] : [['type' => 'text', 'text' => $text]],
                'stop_reason' => $stopReason,
                'usage' => ['input_tokens' => $input, 'output_tokens' => $output, 'cache_read_input_tokens' => $cacheRead],
            ],
        ), $startedAt->modify(\sprintf('+%d seconds', $faker->numberBetween(3, 90))));
    }
}
