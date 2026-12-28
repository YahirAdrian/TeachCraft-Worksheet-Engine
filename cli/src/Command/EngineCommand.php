<?php

namespace TeachCraft\Cli\Command;

use AIGenerator\OpenAIProvider;
use Symfony\Component\Console\Command\Command;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Console\Exception\InvalidArgumentException;
use Symfony\Component\Console\Helper\ProgressIndicator;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use TeachCraft\Engine\Exceptions\ConfigurationException;

abstract class EngineCommand extends Command
{
    /**
     * A required option; a missing value is a usage error (exit code 2).
     */
    protected function requireOption(InputInterface $input, string $name): string
    {
        $value = $input->getOption($name);

        if (!is_string($value) || $value === '') {
            throw new InvalidArgumentException("The --{$name} option is required.");
        }

        return $value;
    }

    /**
     * The OpenAI provider, configured from OPENAI_API_KEY and the model (--model or TEACHCRAFT_MODEL).
     */
    protected function openAiProvider(InputInterface $input): OpenAIProvider
    {
        // Dotenv (cli/.env) populates $_ENV, not the process environment, so check both.
        $apiKey = ($_ENV['OPENAI_API_KEY'] ?? getenv('OPENAI_API_KEY')) ?: null;

        if ($apiKey === null) {
            throw new ConfigurationException('OPENAI_API_KEY is not set (environment or cli/.env).');
        }

        $model = $input->getOption('model') ?: (($_ENV['TEACHCRAFT_MODEL'] ?? getenv('TEACHCRAFT_MODEL')) ?: null);

        if ($model === null) {
            throw new ConfigurationException('No model given: pass --model or set TEACHCRAFT_MODEL.');
        }

        return new OpenAIProvider(apiKey: $apiKey, model: (string) $model);
    }

    /**
     * @return array<mixed> Decoded JSON object read from a file
     */
    protected function readJsonFile(string $path, string $label): array
    {
        if (!is_file($path)) {
            throw new ConfigurationException("{$label} not found: {$path}");
        }

        $data = json_decode((string) file_get_contents($path), true);

        if (!is_array($data)) {
            throw new ConfigurationException("{$label} is not a valid JSON object: {$path}");
        }

        return $data;
    }

    protected function writeJsonFile(string $path, array $data): void
    {
        $dir = dirname($path);

        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new ConfigurationException("Unable to create the directory: {$dir}");
        }

        file_put_contents($path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /**
     * Run an engine task with a spinner on stderr.
     *
     * The engine logs one info message per stage; each message updates the spinner's text.
     * The spinner is shown only on an interactive terminal (not with --quiet, --json output
     * or redirected stderr). Blocking calls such as the AI request do not animate, so the
     * spinner shows the current stage rather than a live percentage.
     *
     * @template T
     * @param callable(LoggerInterface): T $task
     * @return T
     */
    protected function runWithProgress(OutputInterface $output, string $label, callable $task): mixed
    {
        $errors = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;

        if ($output->isQuiet() || !$errors->isDecorated()) {
            return $task(new NullLogger());
        }

        $indicator = new ProgressIndicator($errors);
        $logger = new class ($indicator) extends AbstractLogger {
            public function __construct(private ProgressIndicator $indicator)
            {
            }

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                if ($level === 'info') {
                    $this->indicator->setMessage((string) $message);
                    $this->indicator->advance();
                }
            }
        };

        $indicator->start($label . '...');

        try {
            $result = $task($logger);
        } catch (\Throwable $e) {
            $indicator->finish("{$label} failed");

            throw $e;
        }

        $indicator->finish("{$label} done");

        return $result;
    }

    /**
     * Warnings go to stderr so that stdout stays clean (important with --json).
     *
     * @param string[] $warnings
     */
    protected function printWarnings(OutputInterface $output, array $warnings): void
    {
        $errors = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;

        foreach ($warnings as $warning) {
            $errors->writeln('warning: ' . $warning);
        }
    }
}
