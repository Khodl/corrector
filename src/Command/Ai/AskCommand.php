<?php

namespace App\Command\Ai;

use App\Ai\AiProviderException;
use App\Ai\QuestionRunner;
use App\Ai\Storage\StoredFileManager;
use App\Enum\Ai\QuestionStatus;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:ai:ask', description: 'Ask the external AI a question, with optional files, structured data and answer schema')]
final class AskCommand extends Command
{
    public function __construct(
        private readonly QuestionRunner $runner,
        private readonly StoredFileManager $fileManager,
        private readonly EntityManagerInterface $entityManager,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('prompt', InputArgument::REQUIRED, 'The question')
            ->addOption('system', null, InputOption::VALUE_REQUIRED, 'System prompt')
            ->addOption('file', 'f', InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'File to attach (PDF, text, image); repeatable')
            ->addOption('data', 'd', InputOption::VALUE_REQUIRED, 'Structured input: a JSON file path or inline JSON')
            ->addOption('schema', 's', InputOption::VALUE_REQUIRED, 'JSON Schema of the answer: a file path or inline JSON')
            ->addOption('model', 'm', InputOption::VALUE_REQUIRED, 'Model (default: AI_DEFAULT_MODEL)')
            ->addOption('provider', null, InputOption::VALUE_REQUIRED, 'Provider (default: AI_DEFAULT_PROVIDER)')
            ->addOption('max-tokens', null, InputOption::VALUE_REQUIRED, 'Maximum answer length in tokens', '16000')
            ->addOption('effort', null, InputOption::VALUE_REQUIRED, 'low, medium, high, xhigh or max')
            ->addOption('async', null, InputOption::VALUE_NONE, 'Queue the question for the Messenger worker')
            ->addOption('no-reuse', null, InputOption::VALUE_NONE, 'Ask again even if an identical question was already answered');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $files = [];
        foreach ($input->getOption('file') as $path) {
            $files[] = $this->fileManager->import($path);
        }
        $this->entityManager->flush();

        $question = $this->runner->prepare(
            prompt: $input->getArgument('prompt'),
            systemPrompt: $input->getOption('system'),
            inputData: $this->readJson($input->getOption('data')),
            outputSchema: $this->readJson($input->getOption('schema')),
            files: $files,
            model: $input->getOption('model'),
            provider: $input->getOption('provider'),
            maxTokens: (int) $input->getOption('max-tokens'),
            effort: $input->getOption('effort'),
        );

        try {
            $question = $this->runner->ask($question, (bool) $input->getOption('async'), !$input->getOption('no-reuse'));
        } catch (AiProviderException $e) {
            $io->error($e->getMessage());
            $io->note(\sprintf('Saved as question %s.', $question->getId()));

            return Command::FAILURE;
        }

        $io->definitionList(
            ['Question' => (string) $question->getId()],
            ['Status' => $question->getStatus()->value],
            ['Model' => $question->getAnsweredBy() ?? $question->getModel()],
            ['Tokens (in / out)' => \sprintf('%s / %s', $question->getInputTokens() ?? '-', $question->getOutputTokens() ?? '-')],
            ['Cost (USD)' => $question->getCostUsd() ?? '-'],
        );

        if (QuestionStatus::Pending === $question->getStatus()) {
            $io->success('Queued. Run "php bin/console messenger:consume async" to answer it.');

            return Command::SUCCESS;
        }
        if (null !== $question->getError()) {
            $io->error($question->getError());
        }
        if (null !== $question->getStructuredOutput()) {
            $output->writeln((string) json_encode($question->getStructuredOutput(), \JSON_PRETTY_PRINT | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES));
        } elseif (null !== $question->getAnswerText()) {
            $output->writeln($question->getAnswerText());
        }

        return QuestionStatus::Succeeded === $question->getStatus() ? Command::SUCCESS : Command::FAILURE;
    }

    /**
     * @return array<mixed>|null
     */
    private function readJson(?string $value): ?array
    {
        if (null === $value || '' === $value) {
            return null;
        }
        $json = is_file($value) ? (string) file_get_contents($value) : $value;
        $decoded = json_decode($json, true, flags: \JSON_THROW_ON_ERROR);
        if (!\is_array($decoded)) {
            throw new \InvalidArgumentException('Expected a JSON object or array.');
        }

        return $decoded;
    }
}
