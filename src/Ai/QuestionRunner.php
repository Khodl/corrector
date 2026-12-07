<?php

namespace App\Ai;

use App\Ai\Storage\RemoteFileManager;
use App\Entity\Ai\Question;
use App\Entity\File\StoredFile;
use App\Enum\Ai\QuestionStatus;
use App\Message\Ai\AnswerQuestion;
use App\Repository\Ai\QuestionRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Entry point to ask an external AI something. Every step is saved before moving on:
 * the question, the provider copies of its files, then the raw answer (or the error).
 * An identical question already answered is reused instead of paying for it again.
 */
class QuestionRunner
{
    /**
     * @param ServiceLocator<AiProviderInterface> $providers
     */
    public function __construct(
        #[AutowireLocator(AiProviderInterface::TAG, defaultIndexMethod: 'getName')]
        private readonly ServiceLocator $providers,
        private readonly RemoteFileManager $remoteFiles,
        private readonly QuestionRepository $repository,
        private readonly EntityManagerInterface $entityManager,
        private readonly MessageBusInterface $bus,
        private readonly ClockInterface $clock,
        #[Autowire('%env(AI_DEFAULT_PROVIDER)%')]
        private readonly string $defaultProvider,
        #[Autowire('%env(AI_DEFAULT_MODEL)%')]
        private readonly string $defaultModel,
    ) {
    }

    /**
     * Prepares a question without sending it (use ask() or run() afterwards).
     *
     * @param array<mixed>|null         $inputData    structured data sent with the prompt
     * @param array<string, mixed>|null $outputSchema JSON Schema the answer must follow
     * @param iterable<StoredFile>      $files
     */
    public function prepare(
        string $prompt,
        ?string $systemPrompt = null,
        ?array $inputData = null,
        ?array $outputSchema = null,
        iterable $files = [],
        ?string $model = null,
        ?string $provider = null,
        int $maxTokens = 16000,
        ?string $effort = null,
    ): Question {
        $provider ??= $this->defaultProvider;
        $this->provider($provider); // Fail early on an unknown provider.

        $question = (new Question())
            ->setProvider($provider)
            ->setModel($model ?? $this->defaultModel)
            ->setPrompt($prompt)
            ->setSystemPrompt($systemPrompt)
            ->setInputData($inputData)
            ->setOutputSchema($outputSchema)
            ->setMaxTokens($maxTokens)
            ->setEffort($effort);
        foreach ($files as $file) {
            $question->addFile($file);
        }

        return $question->refreshFingerprint();
    }

    /**
     * Saves the question and answers it now, or in a Messenger worker when $async.
     * With $reuse, an identical question already answered is returned as is.
     *
     * @throws AiProviderException when answered synchronously and the provider fails (the failure is saved)
     */
    public function ask(Question $question, bool $async = false, bool $reuse = true): Question
    {
        $question->refreshFingerprint();
        if ($reuse) {
            $previous = $this->repository->findLatestSucceededByFingerprint((string) $question->getFingerprint());
            if (null !== $previous) {
                return $previous;
            }
        }

        $this->entityManager->persist($question);
        $this->entityManager->flush();

        if ($async) {
            $this->bus->dispatch(new AnswerQuestion($question->getId()));

            return $question;
        }

        return $this->run($question);
    }

    /**
     * Sends a saved question to its provider and saves the outcome.
     *
     * @throws AiProviderException after saving the failure
     */
    public function run(Question $question): Question
    {
        if (\in_array($question->getStatus(), [QuestionStatus::Succeeded, QuestionStatus::Refused], true)) {
            return $question;
        }

        $provider = $this->provider((string) $question->getProvider());
        $question->markRunning($this->clock->now());
        $this->entityManager->flush();

        $prompt = null;
        try {
            $attachments = [];
            foreach ($question->getFiles() as $file) {
                $remoteFile = $this->remoteFiles->ensureUploaded($file, $provider);
                $this->entityManager->flush(); // Keep track of the upload even if the question fails.
                $attachments[] = new AiAttachment((string) $remoteFile->getRemoteId(), (string) $file->getMimeType(), $file->getOriginalName());
            }

            $prompt = new AiPrompt(
                model: (string) $question->getModel(),
                prompt: (string) $question->getPrompt(),
                systemPrompt: $question->getSystemPrompt(),
                outputSchema: $question->getOutputSchema(),
                attachments: $attachments,
                maxTokens: $question->getMaxTokens(),
                effort: $question->getEffort(),
                inputData: $question->getInputData(),
            );
            $answer = $provider->ask($prompt);
        } catch (AiProviderException $e) {
            $question->markFailed($e->getMessage(), $this->clock->now(), null !== $prompt ? ['prompt' => (array) $prompt] : null);
            $this->entityManager->flush();

            throw $e;
        }

        $question->recordAnswer($answer, $this->clock->now());
        $this->entityManager->flush();

        return $question;
    }

    private function provider(string $name): AiProviderInterface
    {
        if (!$this->providers->has($name)) {
            throw new \InvalidArgumentException(\sprintf('Unknown AI provider "%s" (available: %s).', $name, implode(', ', array_keys($this->providers->getProvidedServices()))));
        }

        return $this->providers->get($name);
    }
}
