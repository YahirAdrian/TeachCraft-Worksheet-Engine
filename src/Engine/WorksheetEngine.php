<?php

namespace TeachCraft\Engine;

use AIGenerator\AIProviderInterface;
use AIGenerator\LessonContext;
use AIGenerator\PromptBuilder;
use AIGenerator\ResponseValidator;
use AIGenerator\SchemaLoader;
use AIGenerator\WorksheetGenerator;
use JsonException;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use TeachCraft\Engine\Exceptions\ConfigurationException;
use TeachCraft\Engine\Exceptions\GenerationException;
use TeachCraft\Engine\Exceptions\InspectionException;
use TeachCraft\Engine\Exceptions\RenderException;
use TemplateEngine\OpenMojiResolver;
use TemplateEngine\RenderReport;
use TemplateEngine\Renderer;
use TemplateInspector\TemplateInspector;
use Throwable;

/**
 * Public entry point of the worksheet engine.
 *
 * Each stage can be used on its own (inspect, generate, render), and build()
 * runs all of them. Nothing is read from the environment and nothing is
 * printed; warnings are returned in the results and sent to the logger.
 */
final class WorksheetEngine
{
    private LoggerInterface $logger;
    private string $iconsPath;

    /**
     * @param AIProviderInterface|null $provider The AI provider used by generate() and build(); null for inspect/render only
     * @param string|null $iconsPath Directory of OpenMoji SVGs for lookup: directives (null = bundled assets/icons)
     * @param LoggerInterface|null $logger Optional PSR-3 logger for progress and warnings
     */
    public function __construct(
        private ?AIProviderInterface $provider = null,
        ?string $iconsPath = null,
        ?LoggerInterface $logger = null,
    ) {
        $this->iconsPath = $iconsPath ?? dirname(__DIR__, 2) . '/assets/icons';
        $this->logger = $logger ?? new NullLogger();

        if (!is_dir($this->iconsPath)) {
            $this->logger->warning(
                "OpenMoji icon directory not found: {$this->iconsPath}. lookup: directives will not resolve; "
                . 'install the OpenMoji SVGs or pass iconsPath.'
            );
        }
    }

    /**
     * Inspect a .pptx template and describe the content it requires.
     *
     * @param string $templatePath Path to the .pptx template
     * @param array|string $metadata Template metadata array, or the path to a metadata.json file
     * @throws ConfigurationException If a file is missing
     * @throws InspectionException If the template cannot be inspected
     */
    public function inspect(string $templatePath, array|string $metadata): TemplateSchema
    {
        $this->assertFile($templatePath, 'Template');

        if (is_string($metadata)) {
            $this->assertFile($metadata, 'Metadata');
        }

        $this->logger->info("Inspecting template: {$templatePath}");

        try {
            $inspector = new TemplateInspector();

            $data = is_array($metadata)
                ? $inspector->inspectWithMetadata($templatePath, $metadata)
                : $inspector->inspect($templatePath, $metadata);
        } catch (Throwable $e) {
            throw new InspectionException('Unable to inspect the template: ' . $e->getMessage(), 0, $e);
        }

        return new TemplateSchema($data);
    }

    /**
     * Ask the AI provider for content that matches the schema.
     *
     * @return array The validated content (top-level `slides` array)
     * @throws GenerationException If the provider fails or the content does not match the schema
     */
    public function generate(TemplateSchema $schema, LessonContext $lesson): array
    {
        if ($this->provider === null) {
            throw new ConfigurationException('No AI provider configured; content generation is unavailable.');
        }

        $this->logger->info('Generating content with the AI provider.');

        try {
            return $this->generator()->generateFromSchema($schema->toArray(), $lesson);
        } catch (Throwable $e) {
            throw new GenerationException('Content generation failed: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Bind content to a copy of the template.
     *
     * @param string $templatePath Path to the input .pptx template (never modified)
     * @param array $content Content with a top-level `slides` array
     * @param string $outputPath Destination .pptx path
     * @throws RenderException If the worksheet cannot be rendered
     */
    public function render(string $templatePath, array $content, string $outputPath): RenderReport
    {
        $this->assertFile($templatePath, 'Template');

        $this->logger->info("Rendering worksheet: {$outputPath}");

        try {
            $renderer = new Renderer(new OpenMojiResolver($this->iconsPath), $this->logger);

            return $renderer->render($templatePath, $content, $outputPath);
        } catch (Throwable $e) {
            throw new RenderException('Rendering failed: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Run inspect → (generate) → render for one request.
     *
     * @throws ConfigurationException For invalid requests or missing files
     * @throws InspectionException, GenerationException, RenderException For stage failures
     */
    public function build(WorksheetRequest $request): WorksheetResult
    {
        $schema = $this->inspect(
            $request->templatePath,
            $request->metadataPath ?? $request->metadata,
        );

        $schemaPath = $this->writeJson($request->schemaOutPath, $schema->toArray());

        if ($request->content !== null) {
            $content = $request->content;
            $this->validateContent($content, $schema);
        } else {
            $content = $this->generate($schema, $this->lessonFor($request));
        }

        $contentPath = $this->writeJson($request->contentOutPath, $content);

        $report = $this->render($request->templatePath, $content, $request->outputPath);

        $warnings = [...$schema->getWarnings(), ...$report->warnings];

        if ($request->strict && $warnings !== []) {
            @unlink($request->outputPath);

            throw new RenderException(
                'Strict mode rejected the build with ' . count($warnings) . ' warning(s): '
                . implode(' | ', $warnings)
            );
        }

        return new WorksheetResult(
            outputPath: $report->outputPath,
            slideCount: $report->slideCount,
            schema: $schema,
            content: $content,
            warnings: $warnings,
            schemaPath: $schemaPath,
            contentPath: $contentPath,
        );
    }

    private function generator(): WorksheetGenerator
    {
        return new WorksheetGenerator(
            new SchemaLoader(),
            new PromptBuilder(),
            $this->provider,
            new ResponseValidator(),
        );
    }

    private function validateContent(array $content, TemplateSchema $schema): void
    {
        try {
            $this->generator()->validateContent($content, $schema->toArray());
        } catch (Throwable $e) {
            throw new GenerationException('Supplied content does not match the template: ' . $e->getMessage(), 0, $e);
        }
    }

    private function lessonFor(WorksheetRequest $request): LessonContext
    {
        if ($request->lessonPath === null) {
            return LessonContext::fromArray($request->lesson ?? []);
        }

        $this->assertFile($request->lessonPath, 'Lesson');

        try {
            return LessonContext::fromFile($request->lessonPath);
        } catch (Throwable $e) {
            throw new ConfigurationException('Unable to read the lesson: ' . $e->getMessage(), 0, $e);
        }
    }

    private function writeJson(?string $path, array $data): ?string
    {
        if ($path === null) {
            return null;
        }

        try {
            $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new ConfigurationException("Unable to encode JSON for {$path}: " . $e->getMessage(), 0, $e);
        }

        $dir = dirname($path);

        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new ConfigurationException("Unable to create the directory: {$dir}");
        }

        if (file_put_contents($path, $json) === false) {
            throw new ConfigurationException("Unable to write: {$path}");
        }

        return $path;
    }

    private function assertFile(string $path, string $label): void
    {
        if (!is_file($path)) {
            throw new ConfigurationException("{$label} not found: {$path}");
        }
    }
}
