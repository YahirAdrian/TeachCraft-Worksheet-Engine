# TeachCraft Worksheet Generation Engine 

<p align="center" style="margin-bottom: 32px;">
     <img alt="TeachCraft Worksheet Engine icon" src="assets/engine_icon.svg" width="256"/>
     <br/>
</div>



TeachCraft is an AI-powered platform for creating customizable, print-friendly English learning materials from reusable PowerPoint templates.

The Worksheet Generation Engine is the core system that turns a contributor-created .pptx template and a teacher's lesson requirements into a completed worksheet. It is intentionally divided into three independent layers so that template analysis, AI content generation, and PowerPoint rendering remain decoupled.

> ***In TeachCraft, a worksheet can refer to any printable educational material, including worksheets, flashcards, quizzes, games, graphics, and cheatsheets.***

## Using the Engine as a Composer Dependency

The engine is a Composer library. Your application passes in a template, its metadata and the lesson, and gets back a finished `.pptx` along with the schema, the content and any warnings. The engine prints nothing and reads nothing from the environment: all configuration goes through constructors.

For a complete project built this way, see the TeachCraft Worksheet CLI (`yahir-adrian/teachcraft-worksheet-cli`), which lives in its own repository.

### Requirements

- PHP 8.3.38 or newer, with the `dom`, `json` and `zip` extensions (`mbstring` is recommended)
- Composer 2
- An OpenAI API key, or your own [AI provider](#custom-ai-provider). Only content generation needs one.
- The [OpenMoji](https://openmoji.org) SVG files, if your templates use `lookup:` directives (see [Icons](#icons))

### Installation

The package is not on Packagist, so add its GitHub repository to your project's `composer.json`. The `allow-plugins` entry approves a plugin used by the OpenAI client.

```json
{
    "repositories": [
        {
            "type": "vcs",
            "url": "https://github.com/YahirAdrian/TeachCraft-Worksheet-Engine"
        }
    ],
    "config": {
        "allow-plugins": {
            "php-http/discovery": true
        }
    }
}
```

Then require it:

```bash
composer require yahir-adrian/teachcraft-worksheet-engine:^0.1.1
```

Use `0.1.1` or newer. Version `0.1.0` predates the `WorksheetEngine` API described here.

### Quick start

`build()` runs all three stages in one call:

```php
<?php

require __DIR__ . '/vendor/autoload.php';

use AIGenerator\OpenAIProvider;
use TeachCraft\Engine\Exceptions\EngineException;
use TeachCraft\Engine\WorksheetEngine;
use TeachCraft\Engine\WorksheetRequest;

$engine = new WorksheetEngine(
    provider: new OpenAIProvider(
        apiKey: getenv('OPENAI_API_KEY'),
        model: getenv('TEACHCRAFT_MODEL'), // an OpenAI model that supports reasoning effort
    ),
    iconsPath: __DIR__ . '/assets/openmoji',
);

try {
    $result = $engine->build(new WorksheetRequest(
        templatePath: __DIR__ . '/templates/flashcards.pptx',
        outputPath: __DIR__ . '/output/worksheet.pptx',
        metadata: [
            'title' => 'Flashcards',
            'description' => 'A set of flashcards with images and text vocabulary.',
            'instructions' => 'Show the cards in class to practice vocabulary.',
            'prompt_instructions' => 'Generate short vocabulary that is easy to represent with emojis.',
        ],
        lesson: [
            'lesson' => [
                'language' => 'English',
                'cefr' => 'A1',
                'topic' => 'Present Simple',
                'vocabulary' => 'Routines',
            ],
            'teacher' => [
                'instructions' => 'Use vocabulary for habits, routines or hobbies.',
            ],
        ],
    ));
} catch (EngineException $e) {
    exit('Worksheet failed: ' . $e->getMessage() . PHP_EOL);
}

echo "{$result->outputPath} ({$result->slideCount} slides)" . PHP_EOL;

foreach ($result->warnings as $warning) {
    echo "Warning: {$warning}" . PHP_EOL;
}
```

The template is never modified. Missing output directories are created, and an existing output file is overwritten.

### Request options

| `WorksheetRequest` argument | Purpose |
|---|---|
| `templatePath`, `outputPath` | Input template and destination `.pptx`. Required. |
| `metadata` or `metadataPath` | Template metadata, as an array or a JSON file. Provide exactly one. |
| `lesson` or `lessonPath` | Lesson and teacher input, as an array or a JSON file. Provide at most one. |
| `content` | Existing content to render. The AI provider is not called. |
| `schemaOutPath`, `contentOutPath` | Also save the schema or the content as JSON. |
| `strict` | Fail on any warning and delete the output file. Default: `false`. |

`build()` returns a `WorksheetResult` with `outputPath`, `slideCount`, `schema`, `content`, `warnings`, `schemaPath` and `contentPath`.

### Running the stages separately

Call the stages yourself to cache a schema, or to let a teacher review the content before it is rendered:

```php
use AIGenerator\LessonContext;

$schema = $engine->inspect($templatePath, $metadata); // metadata array or path to a JSON file

$content = $engine->generate($schema, LessonContext::fromArray([
    'lesson' => ['topic' => 'Present Simple', 'cefr' => 'A1'],
    'teacher' => ['instructions' => 'Use vocabulary for daily routines.'],
]));

$report = $engine->render($templatePath, $content, $outputPath);
```

`inspect()` and `render()` make no AI call, so `new WorksheetEngine()` without a provider is enough for them. `render()` does not check the content against the template. To check edited content first, pass it to `build()` as `content`.

### Custom AI provider

Implement `AIProviderInterface` to use another AI service, or to return fixed content in tests. `generate()` must return a JSON object as a string:

```php
use AIGenerator\AIProviderInterface;

final class MyProvider implements AIProviderInterface
{
    public function generate(string $systemPrompt, string $userPrompt): string
    {
        // Call your AI service with both prompts and return its raw JSON output.
    }
}

$engine = new WorksheetEngine(new MyProvider());
```

### Icons

`lookup:` directives insert OpenMoji SVGs named by Unicode code point, such as `1F6D2.svg`. **The icons are not included in the package.** Download them from OpenMoji and pass their folder as `iconsPath`. Without them the worksheet still renders, but each unresolved icon adds a warning.

### Errors and logging

Every engine exception extends `TeachCraft\Engine\Exceptions\EngineException`:

| Exception | Raised when |
|---|---|
| `ConfigurationException` | A file is missing, the request is invalid, or no provider is configured. |
| `InspectionException` | The template cannot be read or inspected. |
| `GenerationException` | The provider fails, or the content does not match the template. |
| `RenderException` | The worksheet cannot be rendered, or strict mode rejected its warnings. |

To follow progress, pass any PSR-3 logger as the `logger` argument of `WorksheetEngine`.

## Engine Layers

The engine separates the system into three independent layers:

1. **Template Inspection** – Describes what content should be generated from a `.pptx`template using a custom DSL (Domain-Specific Language) stored in PowerPoint object names. And  generates a `schema.json` to define the content to be generated.
2. **AI Generation** – Generates structured educational content through an AI provided in JSON format, outputing a `content.json` result.
3. **Template Generator** – Takes the `content.json`and injects the generated content into a `.pptx` template using a custom DSL .

This architecture completely decouples **content generation** from **presentation**, allowing any AI provider and any PowerPoint template to work together.

## Architecture Overview

The generation workflow is divided into three layers:

```
PPTX Template
     │
     ▼
┌──────────────────────────┐
│  1. Template Inspector   │
│  src/Inspector           │
└────────────┬─────────────┘
             │
             │ schema.json (template metadad + schema)
             │
             ▼
┌──────────────────────────┐
│  2. AI Generator         │
│  src/AiGenerator         │
└────────────┬─────────────┘
             │
             │ content.json (generated from schema)
             ▼
┌──────────────────────────┐
│  3. Template Engine      │
│  src/TemplateEngine      │
└────────────┬─────────────┘
             │
             ▼
      Generated PPTX
             │
             ▼
         PDF Export
```

Each layer has a single primary responsibility and communicates with the next layer through structured data contracts.

## Project Structure

```
.
├── index.php              ← demo runner for this repository
├── composer.json          ← package definition
├── src/
│   ├── Engine/            ← Public API (WorksheetEngine, request, result, exceptions)
│   ├── Inspector/         ← Template Inspector classes
│   ├── AiGenerator/       ← AI Generator classes
│   └── TemplateEngine/    ← Template Engine classes
├── template/              ← demo files, not tracked in git
│   ├── input/             ← template.pptx + metadata.json + lesson.json
│   ├── schema/            ← schema.json (Inspector output)
│   ├── content/           ← content.json (AI output)
│   └── result/            ← generated.pptx (final worksheet)
├── tests/                 ← unit tests for all layers
├── docs/
│   ├── template_inspector.md
│   ├── ai_generator.md
│   ├── template_generator.md
│   ├── contracts.md
│   └── code_conventions.md
└── README.md
```

The root `README.md` provides the high-level architecture of the generation engine. Implementation rules, data contracts, validation behavior, and technical details belong in the corresponding documents under `/docs`.



## End-to-End Generation Flow

A complete worksheet generation follows this sequence:

```text
1. Contributor uploads a PPTX template
                │
                ▼
2. Template Inspector analyzes the template
                │
                ▼
3. Template content schema is produced
                │
                ▼
4. Teacher selects the template and enters lesson requirements
                │
                ▼
5. AI Generator creates structured educational JSON
                │
                ▼
6. Template Engine binds the JSON to the PPTX template
                │
                ▼
7. Final PPTX worksheet is generated
                │
                ▼
8. Worksheet can be converted to PDF for printing
```

This separation keeps the three concerns independent:

```text
Template Inspector  →  What does this template require?
AI Generator        →  What educational content should fill it?
Template Engine     →  How is that content rendered in the template?
```

## Running the Demo in This Repository

When working on the engine itself, `index.php` runs the full pipeline on local files. It is not part of the installed package.

1. Run `composer install`.
2. Add `template.pptx`, `metadata.json` and `lesson.json` to `template/input/`.
3. Export the API key and model, then run the script:

```bash
export OPENAI_API_KEY=your-api-key
export TEACHCRAFT_MODEL=your-model-name
php index.php
```

The script writes `template/schema/schema.json`, `template/content/content.json` and `template/result/generated.pptx`. Errors are reported to `STDERR` and exit with code 1.

---
## Documentation

Detailed behavior for each layer is defined separately:

| Layer | Specification |
|---|---|
| Template Inspector | [`docs/template_inspector.md`](./docs/template_inspector.md) |
| AI Generator | [`docs/ai_generator.md`](./docs/ai_generator.md) |
| Template Engine | [`docs/template_generator.md`](./docs/template_generator.md) |

These specifications should be treated as the implementation source of truth for their respective modules. This `README.md` remains intentionally high level and serves as the main entry point to the Worksheet Generation Engine.

---

## Relationship to TeachCraft

The Worksheet Generation Engine is one subsystem of the larger TeachCraft application.

At the application level, TeachCraft provides features such as:

- worksheet/template discovery,
- template publishing,
- AI customization,
- generated worksheet storage,
- PPTX/PDF generation,
- and printable material delivery.

The three layers in this repository focus specifically on the pipeline that transforms a reusable PowerPoint template and teacher requirements into a generated educational worksheet.
