<?php

namespace TeachCraft\Engine\Tests\TemplateEngine;

use PHPUnit\Framework\TestCase;
use TeachCraft\Engine\Tests\Support\Fixtures;
use TemplateEngine\JSONContext;
use TemplateEngine\MediaManager;
use TemplateEngine\OpenMojiResolver;
use TemplateEngine\OpenXMLPackage;
use TemplateEngine\Slide;
use TemplateEngine\TemplateProcessor;

/**
 * Lookup and repeated-binding behaviour of the template processor.
 */
final class TemplateProcessorTest extends TestCase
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

    public function testLookupReusesRelationshipAndKeepsGeometry(): void
    {
        $icons = Fixtures::icons($this->dir, ['2615', '1F68C']);
        $template = Fixtures::pptx($this->dir, [
            Fixtures::pictureShape(1, 'lookup:icon1')
            . Fixtures::pictureShape(2, 'lookup:icon1*')
            . Fixtures::pictureShape(3, 'lookup:icon2'),
        ]);

        $package = new OpenXMLPackage($template);
        $slide = new Slide($package->getSlideXML(1));
        $processor = new TemplateProcessor($slide, $package, new OpenMojiResolver($icons), 1);
        $processor->process(new JSONContext(['icon1' => '2615', 'icon2' => '1F68C']));
        $package->replaceSlide(1, $slide->getXml());
        $package->close();

        $xml = Fixtures::readPart($template, 'ppt/slides/slide1.xml');
        $rels = Fixtures::readPart($template, 'ppt/slides/_rels/slide1.xml.rels');
        $types = Fixtures::readPart($template, '[Content_Types].xml');

        $this->assertNotNull(Fixtures::readPart($template, 'ppt/media/lookup_2615.svg'));
        $this->assertNotNull(Fixtures::readPart($template, 'ppt/media/lookup_1F68C.svg'));
        $this->assertStringContainsString('Extension="svg"', $types);
        $this->assertStringContainsString('../media/lookup_2615.svg', $rels);
        $this->assertStringContainsString('../media/lookup_1F68C.svg', $rels);

        preg_match('/name="lookup:icon1"[^>]*>.*?r:embed="([^"]+)"/s', $xml, $m1);
        preg_match('/name="lookup:icon1\*"[^>]*>.*?r:embed="([^"]+)"/s', $xml, $m1Star);
        preg_match('/name="lookup:icon2"[^>]*>.*?r:embed="([^"]+)"/s', $xml, $m2);

        $this->assertArrayHasKey(1, $m1);
        $this->assertSame($m1[1], $m1Star[1], 'lookup:icon1 and lookup:icon1* should share a relationship');
        $this->assertNotSame($m1[1], $m2[1], 'lookup:icon2 should use its own relationship');
        $this->assertNotSame('rId1', $m1[1]);
        $this->assertStringContainsString('<a:off x="100" y="200"/><a:ext cx="300" cy="400"/>', $xml);
    }

    public function testLookupWithMissingIconWarnsAndKeepsPlaceholder(): void
    {
        $icons = Fixtures::icons($this->dir, []);
        $template = Fixtures::pptx($this->dir, [Fixtures::pictureShape(1, 'lookup:icon1')]);

        $package = new OpenXMLPackage($template);
        $slide = new Slide($package->getSlideXML(1));
        $processor = new TemplateProcessor($slide, $package, new OpenMojiResolver($icons), 1);
        $processor->process(new JSONContext(['icon1' => '0000']));
        $package->close();

        $this->assertCount(1, $processor->getWarnings());
        $this->assertStringContainsString("No asset for '0000'", $processor->getWarnings()[0]);
    }

    public function testRepeatedRBindFillsEachGroupInOrder(): void
    {
        $xml = Fixtures::slideXml(
            Fixtures::group(1, 'repeat:characters',
                Fixtures::textShape(2, 'rbind:answers') . Fixtures::textShape(3, 'rbind:answers'))
            . Fixtures::group(4, 'repeat:characters',
                Fixtures::textShape(5, 'rbind:answers') . Fixtures::textShape(6, 'rbind:answers'))
        );

        $slide = new Slide($xml);
        $processor = new TemplateProcessor($slide);
        $processor->process(new JSONContext([
            'characters' => [
                ['answers' => ['answer1', 'answer2']],
                ['answers' => ['answer3', 'answer4']],
            ],
        ]));

        $groups = $slide->getShapes();
        $this->assertSame(['answer1', 'answer2'], array_map(static fn ($s) => $s->getText(), $groups[0]->getChildren()));
        $this->assertSame(['answer3', 'answer4'], array_map(static fn ($s) => $s->getText(), $groups[1]->getChildren()));
    }
}
