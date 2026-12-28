<?php

namespace TeachCraft\Engine\Tests\Inspector;

use PHPUnit\Framework\TestCase;
use TeachCraft\Engine\Tests\Support\Fixtures;
use TemplateInspector\SchemaBuilder;
use TemplateInspector\Slide;
use TemplateInspector\TemplateValidator;

final class SchemaBuilderTest extends TestCase
{
    public function testBuildsSchemaForBindRepeatAndIgnore(): void
    {
        $xml = Fixtures::slideXml(
            Fixtures::textShape(1, 'bind:title')
            . Fixtures::pictureShape(2, 'ignore')
            . Fixtures::group(3, 'repeat:characters', Fixtures::textShape(5, 'rbind:answers'))
        );

        $validator = new TemplateValidator();
        $builder = new SchemaBuilder($validator);
        $schema = $builder->build([new Slide($xml)]);

        $this->assertSame(
            ['slides' => [[
                'title' => 'string',
                'characters' => [['answers' => ['string']]],
            ]]],
            $schema
        );
        $this->assertSame(
            ['slides' => 1, 'characters' => 1, 'answers_per_characters' => 1],
            $builder->getRequirements()
        );
        $this->assertSame([], $validator->getWarnings());
    }

    public function testImageDirectiveIsNotInTheSchemaAndWarns(): void
    {
        $xml = Fixtures::slideXml(Fixtures::pictureShape(1, 'image:portrait'));

        $validator = new TemplateValidator();
        $schema = (new SchemaBuilder($validator))->build([new Slide($xml)]);

        $this->assertSame(['slides' => [[]]], $schema);
        $this->assertTrue($validator->hasWarnings());
    }

    public function testAssetDirectiveIsNotSupportedAndWarns(): void
    {
        $xml = Fixtures::slideXml(
            Fixtures::group(1, 'repeat:clues',
                Fixtures::pictureShape(2, 'asset:icon')
                . Fixtures::textShape(3, 'bind:label')
            )
        );

        $validator = new TemplateValidator();
        $builder = new SchemaBuilder($validator);
        $schema = $builder->build([new Slide($xml)]);

        $this->assertSame(['slides' => [['clues' => [['label' => 'string']]]]], $schema);
        $this->assertSame(['slides' => 1, 'clues' => 1], $builder->getRequirements());
        $this->assertTrue($validator->hasWarnings(), 'asset: should produce an unsupported-directive warning');
    }

    public function testRbindOutsideRepeatIsSkippedWithWarning(): void
    {
        $xml = Fixtures::slideXml(Fixtures::textShape(1, 'rbind:answers'));

        $validator = new TemplateValidator();
        $schema = (new SchemaBuilder($validator))->build([new Slide($xml)]);

        $this->assertSame(['slides' => [[]]], $schema);
        $this->assertTrue($validator->hasWarnings());
    }

    public function testLookupReuseDoesNotDuplicateFields(): void
    {
        $xml = Fixtures::slideXml(
            Fixtures::pictureShape(1, 'lookup:icon1')
            . Fixtures::pictureShape(2, 'lookup:icon2')
            . Fixtures::pictureShape(3, 'lookup:icon1*')
            . Fixtures::pictureShape(4, 'lookup:icon2*')
        );

        $validator = new TemplateValidator();
        $schema = (new SchemaBuilder($validator))->build([new Slide($xml)]);

        $this->assertSame(['slides' => [['icon1' => 'emoji_unicode', 'icon2' => 'emoji_unicode']]], $schema);
        $this->assertSame([], $validator->getWarnings());
    }

    public function testStarredLookupWithoutDeclarationWarns(): void
    {
        $xml = Fixtures::slideXml(Fixtures::pictureShape(1, 'lookup:icon1*'));

        $validator = new TemplateValidator();
        $schema = (new SchemaBuilder($validator))->build([new Slide($xml)]);

        $this->assertSame(['slides' => [['icon1' => 'emoji_unicode']]], $schema);
        $this->assertTrue($validator->hasWarnings());
    }

    public function testLookupOnNonPictureWarnsButIsExposed(): void
    {
        $xml = Fixtures::slideXml(Fixtures::textShape(1, 'lookup:icon1'));

        $validator = new TemplateValidator();
        $schema = (new SchemaBuilder($validator))->build([new Slide($xml)]);

        $this->assertSame(['slides' => [['icon1' => 'emoji_unicode']]], $schema);
        $this->assertTrue($validator->hasWarnings());
    }

    public function testEmptyLookupFieldIsSkippedWithWarning(): void
    {
        $xml = Fixtures::slideXml(Fixtures::pictureShape(1, 'lookup:'));

        $validator = new TemplateValidator();
        $schema = (new SchemaBuilder($validator))->build([new Slide($xml)]);

        $this->assertSame(['slides' => [[]]], $schema);
        $this->assertTrue($validator->hasWarnings());
    }

    public function testSlideCountIsReportedPerSlide(): void
    {
        $slides = [];
        for ($i = 1; $i <= 3; $i++) {
            $slides[] = new Slide(Fixtures::slideXml(Fixtures::textShape($i, "bind:title")));
        }

        $validator = new TemplateValidator();
        $builder = new SchemaBuilder($validator);
        $schema = $builder->build($slides);

        $this->assertCount(3, $schema['slides']);
        $this->assertSame(['slides' => 3], $builder->getRequirements());
        $this->assertSame([], $validator->getWarnings());
    }
}
