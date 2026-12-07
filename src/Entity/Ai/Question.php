<?php

namespace App\Entity\Ai;

use App\Entity\File\StoredFile;
use App\Ai\AiAnswer;
use App\Entity\Trait\TimestampableTrait;
use App\Entity\Trait\UuidTrait;
use App\Enum\Ai\QuestionStatus;
use App\Repository\Ai\QuestionRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * One question asked to an external AI, and everything about its answer:
 * the exact request and raw response, usage, cost, timing and errors.
 */
#[ORM\Entity(repositoryClass: QuestionRepository::class)]
#[ORM\Index(columns: ['fingerprint'])]
#[ORM\Index(columns: ['status'])]
class Question
{
    use UuidTrait;
    use TimestampableTrait;

    #[ORM\Column(length: 50)]
    private ?string $provider = null;

    #[ORM\Column(length: 100)]
    private ?string $model = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $systemPrompt = null;

    #[ORM\Column(type: Types::TEXT)]
    #[Assert\NotBlank]
    private ?string $prompt = null;

    /**
     * Structured data given with the question (sent as JSON before the prompt).
     *
     * @var array<mixed>|null
     */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $inputData = null;

    /**
     * JSON Schema of the expected answer; null for a free-text answer.
     *
     * @var array<string, mixed>|null
     */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $outputSchema = null;

    /**
     * @var Collection<int, StoredFile>
     */
    #[ORM\ManyToMany(targetEntity: StoredFile::class)]
    #[ORM\OrderBy(['originalName' => 'ASC'])]
    private Collection $files;

    #[ORM\Column]
    #[Assert\Positive]
    private int $maxTokens = 16000;

    /** low / medium / high / xhigh / max; null for the provider default. */
    #[ORM\Column(length: 10, nullable: true)]
    private ?string $effort = null;

    /** Hash of everything that determines the answer, to reuse a stored answer. */
    #[ORM\Column(length: 64)]
    private ?string $fingerprint = null;

    #[ORM\Column(length: 20, enumType: QuestionStatus::class)]
    private QuestionStatus $status = QuestionStatus::Pending;

    #[ORM\Column]
    private int $attempts = 0;

    /** @var array<string, mixed>|null */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $rawRequest = null;

    /** @var array<string, mixed>|null */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $rawResponse = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $answerText = null;

    /** @var array<string, mixed>|null */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $structuredOutput = null;

    /** Model that actually answered (may differ from $model after a server-side fallback). */
    #[ORM\Column(length: 100, nullable: true)]
    private ?string $answeredBy = null;

    #[ORM\Column(length: 30, nullable: true)]
    private ?string $stopReason = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $providerRequestId = null;

    #[ORM\Column(nullable: true)]
    private ?int $inputTokens = null;

    #[ORM\Column(nullable: true)]
    private ?int $outputTokens = null;

    #[ORM\Column(nullable: true)]
    private ?int $cacheReadInputTokens = null;

    #[ORM\Column(nullable: true)]
    private ?int $cacheCreationInputTokens = null;

    /** Estimated cost in US dollars, from the provider's list prices. */
    #[ORM\Column(type: Types::DECIMAL, precision: 12, scale: 6, nullable: true)]
    private ?string $costUsd = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $error = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $startedAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $completedAt = null;

    #[ORM\Column(nullable: true)]
    private ?int $durationMs = null;

    public function __construct()
    {
        $this->files = new ArrayCollection();
    }

    /**
     * Same provider, model, prompts, schema, settings and file contents => same fingerprint.
     */
    public function computeFingerprint(): string
    {
        $hashes = array_map(static fn (StoredFile $file) => $file->getSha256(), $this->files->toArray());
        sort($hashes);

        return hash('sha256', json_encode([
            $this->provider,
            $this->model,
            $this->systemPrompt,
            $this->prompt,
            $this->inputData,
            $this->outputSchema,
            $this->maxTokens,
            $this->effort,
            $hashes,
        ], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE));
    }

    public function refreshFingerprint(): static
    {
        $this->fingerprint = $this->computeFingerprint();

        return $this;
    }

    public function markRunning(\DateTimeImmutable $now): static
    {
        $this->status = QuestionStatus::Running;
        ++$this->attempts;
        $this->startedAt = $now;
        $this->completedAt = null;
        $this->durationMs = null;
        $this->error = null;

        return $this;
    }

    public function recordAnswer(AiAnswer $answer, \DateTimeImmutable $now): static
    {
        $this->status = $answer->refused ? QuestionStatus::Refused : QuestionStatus::Succeeded;
        $this->answeredBy = $answer->model;
        $this->answerText = $answer->text;
        $this->structuredOutput = $answer->structuredOutput;
        $this->stopReason = $answer->stopReason;
        $this->providerRequestId = $answer->requestId;
        $this->inputTokens = $answer->inputTokens;
        $this->outputTokens = $answer->outputTokens;
        $this->cacheReadInputTokens = $answer->cacheReadInputTokens;
        $this->cacheCreationInputTokens = $answer->cacheCreationInputTokens;
        $this->costUsd = $answer->costUsd;
        $this->rawRequest = $answer->rawRequest;
        $this->rawResponse = $answer->rawResponse;

        if (QuestionStatus::Succeeded === $this->status && null !== $this->outputSchema && null === $this->structuredOutput) {
            // Usually a truncated answer (stop reason "max_tokens"): the raw response is kept for inspection.
            $this->status = QuestionStatus::Failed;
            $this->error = \sprintf('The answer is not valid JSON for the requested schema (stop reason: %s).', $this->stopReason ?? 'unknown');
        }

        return $this->finish($now);
    }

    /**
     * @param array<string, mixed>|null $rawRequest
     */
    public function markFailed(string $error, \DateTimeImmutable $now, ?array $rawRequest = null): static
    {
        $this->status = QuestionStatus::Failed;
        $this->error = $error;
        $this->rawRequest = $rawRequest ?? $this->rawRequest;

        return $this->finish($now);
    }

    private function finish(\DateTimeImmutable $now): static
    {
        $this->completedAt = $now;
        if (null !== $this->startedAt) {
            $this->durationMs = (int) round(((float) $now->format('U.u') - (float) $this->startedAt->format('U.u')) * 1000);
        }

        return $this;
    }

    public function getProvider(): ?string
    {
        return $this->provider;
    }

    public function setProvider(string $provider): static
    {
        $this->provider = $provider;

        return $this;
    }

    public function getModel(): ?string
    {
        return $this->model;
    }

    public function setModel(string $model): static
    {
        $this->model = $model;

        return $this;
    }

    public function getSystemPrompt(): ?string
    {
        return $this->systemPrompt;
    }

    public function setSystemPrompt(?string $systemPrompt): static
    {
        $this->systemPrompt = $systemPrompt;

        return $this;
    }

    public function getPrompt(): ?string
    {
        return $this->prompt;
    }

    public function setPrompt(string $prompt): static
    {
        $this->prompt = $prompt;

        return $this;
    }

    /**
     * @return array<mixed>|null
     */
    public function getInputData(): ?array
    {
        return $this->inputData;
    }

    /**
     * @param array<mixed>|null $inputData
     */
    public function setInputData(?array $inputData): static
    {
        $this->inputData = $inputData;

        return $this;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getOutputSchema(): ?array
    {
        return $this->outputSchema;
    }

    /**
     * @param array<string, mixed>|null $outputSchema
     */
    public function setOutputSchema(?array $outputSchema): static
    {
        $this->outputSchema = $outputSchema;

        return $this;
    }

    /**
     * @return Collection<int, StoredFile>
     */
    public function getFiles(): Collection
    {
        return $this->files;
    }

    public function addFile(StoredFile $file): static
    {
        if (!$this->files->contains($file)) {
            $this->files->add($file);
        }

        return $this;
    }

    public function removeFile(StoredFile $file): static
    {
        $this->files->removeElement($file);

        return $this;
    }

    public function getMaxTokens(): int
    {
        return $this->maxTokens;
    }

    public function setMaxTokens(int $maxTokens): static
    {
        $this->maxTokens = $maxTokens;

        return $this;
    }

    public function getEffort(): ?string
    {
        return $this->effort;
    }

    public function setEffort(?string $effort): static
    {
        $this->effort = $effort;

        return $this;
    }

    public function getFingerprint(): ?string
    {
        return $this->fingerprint;
    }

    public function getStatus(): QuestionStatus
    {
        return $this->status;
    }

    public function setStatus(QuestionStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getAttempts(): int
    {
        return $this->attempts;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getRawRequest(): ?array
    {
        return $this->rawRequest;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getRawResponse(): ?array
    {
        return $this->rawResponse;
    }

    public function getAnswerText(): ?string
    {
        return $this->answerText;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getStructuredOutput(): ?array
    {
        return $this->structuredOutput;
    }

    public function getAnsweredBy(): ?string
    {
        return $this->answeredBy;
    }

    public function getStopReason(): ?string
    {
        return $this->stopReason;
    }

    public function getProviderRequestId(): ?string
    {
        return $this->providerRequestId;
    }

    public function getInputTokens(): ?int
    {
        return $this->inputTokens;
    }

    public function getOutputTokens(): ?int
    {
        return $this->outputTokens;
    }

    public function getCacheReadInputTokens(): ?int
    {
        return $this->cacheReadInputTokens;
    }

    public function getCacheCreationInputTokens(): ?int
    {
        return $this->cacheCreationInputTokens;
    }

    public function getCostUsd(): ?string
    {
        return $this->costUsd;
    }

    public function getError(): ?string
    {
        return $this->error;
    }

    public function getStartedAt(): ?\DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function getCompletedAt(): ?\DateTimeImmutable
    {
        return $this->completedAt;
    }

    public function getDurationMs(): ?int
    {
        return $this->durationMs;
    }
}
