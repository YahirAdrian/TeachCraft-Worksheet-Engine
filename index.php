<?php

/**
 * Repository demo runner: runs the full pipeline on template/input/ using the
 * TeachCraft\Engine facade. Other projects should use the facade directly.
 */

require __DIR__ . '/vendor/autoload.php';

use AIGenerator\OpenAIProvider;
use Dotenv\Dotenv;
use TeachCraft\Engine\Exceptions\EngineException;
use TeachCraft\Engine\WorksheetEngine;
use TeachCraft\Engine\WorksheetRequest;

$root = __DIR__;

Dotenv::createImmutable($root)->safeLoad();

$apiKey = getenv('OPENAI_API_KEY') ?: null;
$model = getenv('TEACHCRAFT_MODEL') ?: null;

if (!$apiKey) {
    fwrite(STDERR, 'Error: OPENAI_API_KEY is missing from the environment.' . PHP_EOL);
    exit(1);
}

if (!$model) {
    fwrite(STDERR, 'Error: TEACHCRAFT_MODEL is missing from the environment.' . PHP_EOL);
    exit(1);
}

try {
    $engine = new WorksheetEngine(new OpenAIProvider(apiKey: $apiKey, model: $model));

    $result = $engine->build(new WorksheetRequest(
        templatePath: "{$root}/template/input/template.pptx",
        metadataPath: "{$root}/template/input/metadata.json",
        lessonPath: "{$root}/template/input/lesson.json",
        outputPath: "{$root}/template/result/generated.pptx",
        schemaOutPath: "{$root}/template/schema/schema.json",
        contentOutPath: "{$root}/template/content/content.json",
    ));

    echo 'Schema generated: ' . $result->schemaPath . PHP_EOL;
    echo 'Content generated: ' . $result->contentPath . PHP_EOL;
    echo 'Worksheet generated: ' . $result->outputPath . ' (' . $result->slideCount . ' slides)' . PHP_EOL;

    if ($result->warnings !== []) {
        echo PHP_EOL . 'Warnings:' . PHP_EOL;

        foreach ($result->warnings as $warning) {
            echo '  - ' . $warning . PHP_EOL;
        }
    }

    echo PHP_EOL . '=== Pipeline completed successfully ===' . PHP_EOL;
} catch (EngineException $e) {
    fwrite(STDERR, 'Error: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
