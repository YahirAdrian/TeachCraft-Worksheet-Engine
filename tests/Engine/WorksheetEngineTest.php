<?php

namespace TeachCraft\Engine\Tests\Engine;

use AIGenerator\LessonContext;
use Psr\Log\AbstractLogger;
use PHPUnit\Framework\TestCase;
use TeachCraft\Engine\Exceptions\ConfigurationException;
use TeachCraft\Engine\Exceptions\GenerationException;
use TeachCraft\Engine\Exceptions\InspectionException;
use TeachCraft\Engine\Exceptions\RenderException;
use TeachCraft\Engine\Tests\Support\Fixtures;
use TeachCraft\Engine\Tests\Support\FakeProvider;
use TeachCraft\Engine\WorksheetEngine;
use TeachCraft\Engine\WorksheetRequest;

final class WorksheetEngineTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = Fixtures::tempDir();
    }

    protected function tearDown(): void
    {
        Fixtures::removeDir($this->dir);
    }

    private function provider(string $json): FakeProvider
    {
        return new FakeProvider($json);
    }

    private function twoSlideTemplate(): string
    {
        return Fixtures::pptx($this->dir, [
            Fixtures::textShape(1, 'bind:title') . Fixtures::textShape(2, 'bind:label'),
            Fixtures::textShape(1, 'bind:title') . Fixtures::textShape(2, 'bind:label'),
        ]);
    }

    private const METADATA = [
        'title' => 'Test sheet',
        'description' => 'A test worksheet.',
        'instructions' => 'Read and match.',
        'prompt_instructions' => 'Generate two slides.',
    ];

    private function goodContent(): string
    {
        return json_encode(['slides' => [
            ['title' => 'Alpha', 'label' => 'One'],
            ['title' => 'Beta', 'label' => 'Two'],
        ]]);
    }

    public function testBuildRunsAllStagesAndWritesOutputs(): void
    {
        $template = $this->twoSlideTemplate();
        $provider = $this->provider($this->goodContent());
        $engine = new WorksheetEngine($provider);

        $result = $engine->build(new WorksheetRequest(
            templatePath: $template,
            outputPath: $this->dir . '/out/worksheet.pptx',
            metadata: self::METADATA,
            lesson: ['lesson' => ['topic' => 'Greetings']],
            schemaOutPath: $this->dir . '/out/schema.json',
            contentOutPath: $this->dir . '/out/content.json',
        ));

        $this->assertSame(1, $provider->calls);
        $this->assertSame(2, $result->slideCount);
        $this->assertFileExists($result->outputPath);
        $this->assertFileExists($this->dir . '/out/schema.json');
        $this->assertFileExists($this->dir . '/out/content.json');
        $this->assertSame([], $result->warnings);
        $this->assertStringContainsString('<a:t>Alpha</a:t>', Fixtures::readPart($result->outputPath, 'ppt/slides/slide1.xml'));
        $this->assertStringContainsString('<a:t>Two</a:t>', Fixtures::readPart($result->outputPath, 'ppt/slides/slide2.xml'));
        $this->assertSame('Test sheet', $result->schema->toArray()['template']['title']);
    }

    public function testSuppliedContentSkipsTheProvider(): void
    {
        $provider = $this->provider('not json');
        $engine = new WorksheetEngine($provider);

        $result = $engine->build(new WorksheetRequest(
            templatePath: $this->twoSlideTemplate(),
            outputPath: $this->dir . '/out.pptx',
            metadata: self::METADATA,
            content: json_decode($this->goodContent(), true),
        ));

        $this->assertSame(0, $provider->calls);
        $this->assertStringContainsString('<a:t>Beta</a:t>', Fixtures::readPart($result->outputPath, 'ppt/slides/slide2.xml'));
    }

    public function testSuppliedContentWithWrongSlideCountIsRejected(): void
    {
        $engine = new WorksheetEngine($this->provider('{}'));

        $this->expectException(GenerationException::class);
        $engine->build(new WorksheetRequest(
            templatePath: $this->twoSlideTemplate(),
            outputPath: $this->dir . '/out.pptx',
            metadata: self::METADATA,
            content: ['slides' => [['title' => 'Only one', 'label' => 'x']]],
        ));
    }

    public function testProviderReturningWrongSlideCountIsRejected(): void
    {
        $engine = new WorksheetEngine($this->provider(json_encode(['slides' => [['title' => 'a', 'label' => 'b']]])));

        $this->expectException(GenerationException::class);
        $this->expectExceptionMessageMatches('/returned 1 slides, but the template requires 2/');
        $engine->build(new WorksheetRequest(
            templatePath: $this->twoSlideTemplate(),
            outputPath: $this->dir . '/out.pptx',
            metadata: self::METADATA,
        ));
    }

    public function testInvalidProviderJsonIsGenerationError(): void
    {
        $engine = new WorksheetEngine($this->provider('definitely not json'));

        $this->expectException(GenerationException::class);
        $engine->build(new WorksheetRequest(
            templatePath: $this->twoSlideTemplate(),
            outputPath: $this->dir . '/out.pptx',
            metadata: self::METADATA,
        ));
    }

    public function testStrictModeRejectsWarningsAndRemovesOutput(): void
    {
        $template = Fixtures::pptx($this->dir, [
            Fixtures::textShape(1, 'bind:title') . Fixtures::pictureShape(2, 'image:portrait'),
        ]);
        $output = $this->dir . '/strict.pptx';
        $engine = new WorksheetEngine($this->provider(json_encode(['slides' => [['title' => 'x']]])));

        try {
            $engine->build(new WorksheetRequest(
                templatePath: $template,
                outputPath: $output,
                metadata: self::METADATA,
                strict: true,
            ));
            $this->fail('Strict mode should reject the unsupported image: directive.');
        } catch (RenderException $e) {
            $this->assertStringContainsString('image:portrait', $e->getMessage());
            $this->assertFileDoesNotExist($output);
        }
    }

    public function testNonStrictModeKeepsWarnings(): void
    {
        $template = Fixtures::pptx($this->dir, [
            Fixtures::textShape(1, 'bind:title') . Fixtures::pictureShape(2, 'image:portrait'),
        ]);
        $engine = new WorksheetEngine($this->provider(json_encode(['slides' => [['title' => 'x']]])));

        $result = $engine->build(new WorksheetRequest(
            templatePath: $template,
            outputPath: $this->dir . '/loose.pptx',
            metadata: self::METADATA,
        ));

        $this->assertFileExists($result->outputPath);
        $this->assertCount(2, $result->warnings, 'One warning from the inspector and one from the renderer.');
    }

    public function testRequestNeedsExactlyOneMetadataSource(): void
    {
        $this->expectException(ConfigurationException::class);
        new WorksheetRequest(
            templatePath: 'a.pptx',
            outputPath: 'b.pptx',
            metadataPath: '/x/metadata.json',
            metadata: self::METADATA,
        );
    }

    public function testMissingTemplateIsConfigurationError(): void
    {
        $engine = new WorksheetEngine($this->provider('{}'));

        $this->expectException(ConfigurationException::class);
        $engine->inspect($this->dir . '/missing.pptx', self::METADATA);
    }

    public function testBrokenTemplateIsInspectionError(): void
    {
        $broken = $this->dir . '/broken.pptx';
        file_put_contents($broken, 'not a zip');
        $engine = new WorksheetEngine($this->provider('{}'));

        $this->expectException(InspectionException::class);
        $engine->inspect($broken, self::METADATA);
    }

    public function testMetadataFileAndArrayProduceSameSchema(): void
    {
        $template = $this->twoSlideTemplate();
        $metadataPath = $this->dir . '/metadata.json';
        file_put_contents($metadataPath, json_encode(self::METADATA));
        $engine = new WorksheetEngine($this->provider('{}'));

        $fromFile = $engine->inspect($template, $metadataPath)->toArray();
        $fromArray = $engine->inspect($template, self::METADATA)->toArray();

        $this->assertSame($fromFile, $fromArray);
    }

    public function testGenerateStageCanBeUsedOnItsOwn(): void
    {
        $engine = new WorksheetEngine($this->provider($this->goodContent()));
        $schema = $engine->inspect($this->twoSlideTemplate(), self::METADATA);

        $content = $engine->generate($schema, LessonContext::fromArray(['lesson' => ['topic' => 'Food']]));

        $this->assertSame('Alpha', $content['slides'][0]['title']);
    }

    public function testMissingIconDirectoryIsLoggedNotFatal(): void
    {
        $logger = new class extends AbstractLogger {
            public array $messages = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->messages[] = (string) $message;
            }
        };

        new WorksheetEngine($this->provider('{}'), $this->dir . '/no-such-icons', $logger);

        $this->assertCount(1, $logger->messages);
        $this->assertStringContainsString('OpenMoji icon directory not found', $logger->messages[0]);
    }

    public function testEngineLoadsFromAnotherWorkingDirectory(): void
    {
        $code = 'require ' . var_export(dirname(__DIR__, 2) . '/vendor/autoload.php', true) . ';'
            . 'echo class_exists(\TemplateEngine\Shape::class) && class_exists(\TeachCraft\Engine\WorksheetEngine::class) ? "loaded" : "missing";';

        $process = proc_open(
            [PHP_BINARY, '-d', 'display_errors=stderr', '-r', $code],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            sys_get_temp_dir(),
        );

        $this->assertIsResource($process);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);

        $this->assertSame('loaded', $stdout, "stderr: {$stderr}");
    }
}
