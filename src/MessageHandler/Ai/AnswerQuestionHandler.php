<?php

namespace App\MessageHandler\Ai;

use App\Ai\AiProviderException;
use App\Ai\QuestionRunner;
use App\Message\Ai\AnswerQuestion;
use App\Repository\Ai\QuestionRepository;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;

#[AsMessageHandler]
final readonly class AnswerQuestionHandler
{
    public function __construct(
        private QuestionRepository $repository,
        private QuestionRunner $runner,
    ) {
    }

    public function __invoke(AnswerQuestion $message): void
    {
        $question = $this->repository->find($message->questionId);
        if (null === $question) {
            return; // Deleted in the meantime.
        }

        try {
            $this->runner->run($question);
        } catch (AiProviderException $e) {
            // Rate limits, overload and network errors follow the transport's retry strategy; the rest stops here.
            throw $e->retryable ? $e : new UnrecoverableMessageHandlingException($e->getMessage(), 0, $e);
        }
    }
}
