<?php

namespace TeachCraft\Cli\Command;

use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Psr\Log\LoggerInterface;
use TeachCraft\Engine\WorksheetEngine;

final class InspectCommand extends EngineCommand
{
    protected function configure(): void
    {
        $this
            ->setName('inspect')
            ->setDescription('Describe the content a .pptx template requires (schema.json).')
            ->addArgument('template', InputArgument::REQUIRED, 'Path to the .pptx template')
            ->addOption('metadata', null, InputOption::VALUE_REQUIRED, 'Path to the template metadata.json')
            ->addOption('out', null, InputOption::VALUE_REQUIRED, 'Write the schema here instead of printing it');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $template = (string) $input->getArgument('template');
        $metadata = $this->requireOption($input, 'metadata');

        $schema = $this->runWithProgress(
            $output,
            'Inspecting template',
            static fn (LoggerInterface $logger) => (new WorksheetEngine(null, null, $logger))->inspect($template, $metadata),
        );

        $this->printWarnings($output, $schema->getWarnings());

        $outPath = $input->getOption('out');

        if (is_string($outPath) && $outPath !== '') {
            $this->writeJsonFile($outPath, $schema->toArray());
            $output->writeln("Schema written: {$outPath}");

            return self::SUCCESS;
        }

        $output->writeln($schema->toJson());

        return self::SUCCESS;
    }
}
