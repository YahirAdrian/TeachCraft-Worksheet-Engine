<?php

namespace TeachCraft\Engine\Tests\TemplateEngine;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use TeachCraft\Engine\Tests\Support\Fixtures;
use TemplateEngine\OpenMojiResolver;
use TemplateEngine\Renderer;

final class RendererTest extends TestCase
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

    private function renderer(): Renderer
    {
        return new Renderer(new OpenMojiResolver(Fixtures::icons($this->dir, ['2615', '1F68C'])));
    }

    public function testBindsEachSlideFromItsOwnContent(): void
    {
        $template = Fixtures::pptx($this->dir, [
            Fixtures::textShape(1, 'bind:title') . Fixtures::textShape(2, 'bind:label'),
            Fixtures::textShape(1, 'bind:title') . Fixtures::textShape(2, 'bind:label'),
            Fixtures::textShape(1, 'bind:title') . Fixtures::textShape(2, 'bind:label'),
        ]);
        $output = $this->dir . '/out/worksheet.pptx';

        $report = $this->renderer()->render($template, ['slides' => [
            ['title' => 'Slide One Title', 'label' => 'Slide One Label'],
            ['title' => 'Slide Two Title', 'label' => 'Slide Two Label'],
            ['title' => 'Slide Three Title', 'label' => 'Slide Three Label'],
        ]], $output);

        $this->assertSame(3, $report->slideCount);
        $this->assertSame([], $report->warnings);
        $this->assertFileExists($output);

        for ($n = 1; $n <= 3; $n++) {
            $xml = Fixtures::readPart($output, "ppt/slides/slide{$n}.xml");
            $this->assertStringContainsString("<a:t>Slide {$this->word($n)} Title</a:t>", $xml);
            $this->assertStringNotContainsString('<a:t>placeholder</a:t>', $xml);
        }
    }

    private function word(int $n): string
    {
        return ['One', 'Two', 'Three'][$n - 1];
    }

    public function testTemplateIsNeverModified(): void
    {
        $template = Fixtures::pptx($this->dir, [Fixtures::textShape(1, 'bind:title')]);
        $before = md5_file($template);

        $this->renderer()->render($template, ['slides' => [['title' => 'Changed']]], $this->dir . '/out.pptx');

        $this->assertSame($before, md5_file($template));
    }

    public function testIgnoredSubtreeIsNotBound(): void
    {
        $template = Fixtures::pptx($this->dir, [
            Fixtures::group(1, 'ignore', Fixtures::textShape(2, 'bind:title'))
            . Fixtures::textShape(3, 'bind:label'),
        ]);
        $output = $this->dir . '/out.pptx';

        $report = $this->renderer()->render($template, ['slides' => [['title' => 'Hidden', 'label' => 'Shown']]], $output);

        $xml = Fixtures::readPart($output, 'ppt/slides/slide1.xml');
        $this->assertStringNotContainsString('<a:t>Hidden</a:t>', $xml);
        $this->assertStringContainsString('<a:t>Shown</a:t>', $xml);
        $this->assertSame([], $report->warnings);
    }

    public function testImageDirectiveIsReportedAsUnsupported(): void
    {
        $template = Fixtures::pptx($this->dir, [
            Fixtures::pictureShape(1, 'image:portrait'),
        ]);

        $report = $this->renderer()->render($template, ['slides' => [[]]], $this->dir . '/out.pptx');

        $this->assertCount(1, $report->warnings);
        $this->assertStringContainsString('image:portrait', $report->warnings[0]);
        $this->assertStringContainsString('Slide 1:', $report->warnings[0]);
    }

    public function testMissingValuesAreWarningsNotErrors(): void
    {
        $template = Fixtures::pptx($this->dir, [Fixtures::textShape(1, 'bind:title')]);

        $report = $this->renderer()->render($template, ['slides' => [[]]], $this->dir . '/out.pptx');

        $this->assertCount(1, $report->warnings);
        $this->assertStringContainsString('No value for bind:title', $report->warnings[0]);
    }

    public function testRenderingWritesNothingToStdout(): void
    {
        $template = Fixtures::pptx($this->dir, [
            Fixtures::textShape(1, 'bind:title') . Fixtures::textShape(2, 'bind:missing'),
        ]);

        ob_start();
        $this->renderer()->render($template, ['slides' => [['title' => 'Quiet']]], $this->dir . '/out.pptx');
        $printed = ob_get_clean();

        $this->assertSame('', $printed);
    }

    public function testFailedRenderRemovesPartialOutput(): void
    {
        $template = Fixtures::pptx($this->dir, [Fixtures::textShape(1, 'bind:title')]);
        $output = $this->dir . '/out.pptx';

        try {
            $this->renderer()->render($template, ['slides' => 'not-an-array'], $output);
            $this->fail('Expected a RuntimeException for invalid slides content.');
        } catch (RuntimeException) {
            $this->assertFileDoesNotExist($output);
        }
    }
}
