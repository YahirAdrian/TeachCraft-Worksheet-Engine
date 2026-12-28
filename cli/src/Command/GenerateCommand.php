<?php

namespace TeachCraft\Cli\Command;

use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Psr\Log\LoggerInterface;
use TeachCraft\Engine\WorksheetEngine;
use TeachCraft\Engine\WorksheetRequest;

final class GenerateCommand extends EngineCommand
{
    protected function configure(): void
    {
        $this
            ->setName('generate')
            ->setDescription('Generate a worksheet from a .pptx template and a lesson file.')
            ->addArgument('template', InputArgument::REQUIRED, 'Path to the .pptx template')
            ->addOption('metadata', null, InputOption::VALUE_REQUIRED, 'Path to the template metadata.json')
            ->addOption('lesson', null, InputOption::VALUE_REQUIRED, 'Path to the lesson.json')
            ->addOption('out', null, InputOption::VALUE_REQUIRED, 'Path of the generated .pptx')
            ->addOption('content', null, InputOption::VALUE_REQUIRED, 'Use this content.json instead of calling the AI provider')
            ->addOption('schema-out', null, InputOption::VALUE_REQUIRED, 'Also write the schema JSON to this path')
            ->addOption('content-out', null, InputOption::VALUE_REQUIRED, 'Also write the content JSON to this path')
            ->addOption('model', null, InputOption::VALUE_REQUIRED, 'AI model name (default: TEACHCRAFT_MODEL)')
            ->addOption('strict', null, InputOption::VALUE_NONE, 'Fail if the build produces any warning')
            ->addOption('json', null, InputOption::VALUE_NONE, 'Print a JSON summary on stdout');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $template = (string) $input->getArgument('template');
        $outPath = $this->requireOption($input, 'out');
        $contentFile = $input->getOption('content');

        $provider = is_string($contentFile) ? null : $this->openAiProvider($input);

        $request = new WorksheetRequest(
            templatePath: $template,
            outputPath: $outPath,
            metadataPath: $this->requireOption($input, 'metadata'),
            lessonPath: $this->requireOption($input, 'lesson'),
            content: is_string($contentFile) ? $this->readJsonFile($contentFile, 'Content file') : null,
            schemaOutPath: $input->getOption('schema-out') ?: null,
            contentOutPath: $input->getOption('content-out') ?: null,
            strict: (bool) $input->getOption('strict'),
        );

        $result = $this->runWithProgress(
            $output,
            'Building worksheet',
            static fn (LoggerInterface $logger) => (new WorksheetEngine($provider, null, $logger))->build($request),
        );

        $this->printWarnings($output, $result->warnings);

        if ($input->getOption('json')) {
            $output->writeln(json_encode([
                'output' => $result->outputPath,
                'slides' => $result->slideCount,
                'schema' => $result->schemaPath,
                'content' => $result->contentPath,
                'warnings' => $result->warnings,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

            return self::SUCCESS;
        }

        $output->writeln("Worksheet generated: {$result->outputPath} ({$result->slideCount} slides)");

        return self::SUCCESS;
    }
}
