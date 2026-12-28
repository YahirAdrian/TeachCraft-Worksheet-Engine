<?php

namespace TeachCraft\Engine\Tests\AiGenerator;

use AIGenerator\ResponseValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ResponseValidatorTest extends TestCase
{
    private const SCHEMA = [
        'example_question' => 'string',
        'clues' => [['icon' => 'string', 'label' => 'string']],
        'characters' => [['answers' => ['string']]],
    ];

    private function valid(): array
    {
        return [
            'example_question' => 'Does Mia drink coffee?',
            'clues' => [['icon' => 'coffee', 'label' => 'Drinks in the morning']],
            'characters' => [['answers' => ['coffee', 'by bus']]],
        ];
    }

    public function testAcceptsValidResponse(): void
    {
        (new ResponseValidator())->validate($this->valid(), self::SCHEMA);
        $this->addToAssertionCount(1);
    }

    public function testAcceptsEmptyCollection(): void
    {
        $response = $this->valid();
        $response['characters'] = [];

        (new ResponseValidator())->validate($response, self::SCHEMA);
        $this->addToAssertionCount(1);
    }

    #[DataProvider('invalidResponses')]
    public function testRejectsInvalidResponses(callable $mutate): void
    {
        $response = $this->valid();
        $mutate($response);

        $this->expectException(RuntimeException::class);
        (new ResponseValidator())->validate($response, self::SCHEMA);
    }

    public static function invalidResponses(): array
    {
        return [
            'missing required key' => [static function (array &$r): void { unset($r['clues']); }],
            'wrong scalar type' => [static function (array &$r): void { $r['example_question'] = 123; }],
            'non-string list item' => [static function (array &$r): void { $r['characters'][0]['answers'] = ['ok', 42]; }],
            'non-object list item' => [static function (array &$r): void { $r['clues'][0] = 'not-an-object'; }],
        ];
    }

    public function testSlidesSchemaAcceptsMatchingEntries(): void
    {
        $schema = ['slides' => [['title' => 'string', 'img1' => 'emoji_unicode', 'img2' => 'emoji_unicode']]];
        $response = ['slides' => [
            ['title' => 'Board 1', 'img1' => '1F431', 'img2' => '1F436'],
            ['title' => 'Board 2', 'img1' => '1F437', 'img2' => '1F42E'],
        ]];

        (new ResponseValidator())->validate($response, $schema);
        $this->addToAssertionCount(1);
    }

    public function testSlidesSchemaRejectsBadEntries(): void
    {
        $schema = ['slides' => [['title' => 'string', 'img1' => 'emoji_unicode']]];
        $validator = new ResponseValidator();

        $bad = ['slides' => [['title' => 'x', 'img1' => 'not-a-code']]];
        $this->expectException(RuntimeException::class);
        $validator->validate($bad, $schema);
    }

    public function testSlidesSchemaRejectsNonObjectEntry(): void
    {
        $schema = ['slides' => [['title' => 'string']]];

        $this->expectException(RuntimeException::class);
        (new ResponseValidator())->validate(['slides' => ['oops']], $schema);
    }
}
