<?php

namespace TeachCraft\Cli\Command;

use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Psr\Log\LoggerInterface;
use TeachCraft\Engine\WorksheetEngine;

final class RenderCommand extends EngineCommand
{
    protected function configure(): void
    {
        $this
            ->setName('render')
            ->setDescription('Render an existing content.json into a .pptx template (no AI call).')
            ->addArgument('template', InputArgument::REQUIRED, 'Path to the .pptx template')
            ->addOption('content', null, InputOption::VALUE_REQUIRED, 'Path to the content.json')
            ->addOption('out', null, InputOption::VALUE_REQUIRED, 'Path of the generated .pptx');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $content = $this->readJsonFile($this->requireOption($input, 'content'), 'Content file');
        $outPath = $this->requireOption($input, 'out');

        $template = (string) $input->getArgument('template');

        $report = $this->runWithProgress(
            $output,
            'Rendering worksheet',
            static fn (LoggerInterface $logger) => (new WorksheetEngine(null, null, $logger))->render($template, $content, $outPath),
        );

        $this->printWarnings($output, $report->warnings);
        $output->writeln("Worksheet generated: {$report->outputPath} ({$report->slideCount} slides)");

        return self::SUCCESS;
    }
}
