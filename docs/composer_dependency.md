# Composer dependency requirements

**Status:** Draft 0.1. Analysis of the current code and the proposed design. Section 12 lists the decisions still needed before implementation.

---

## 1. Goal

Turn the Worksheet Generation Engine from a single pipeline script (`index.php`) into a Composer library that another PHP project can install and drive through a small set of classes and functions:

- set the inputs (template `.pptx`, template metadata, lesson and teacher data, AI provider),
- run the engine (inspect → generate → render), either as one call or stage by stage,
- retrieve the outputs (generated `.pptx`, schema, content, warnings) as values, not as console text.

**Milestone 1:** an external CLI program, separate from the library, that depends on this package and generates a worksheet from a template and a lesson file.

Out of scope for this spec: the TeachCraft web application, template authoring UI, PDF export, and the `image:` directive (AI image generation). See section 12.

---

## 2. Current State

| Layer | Namespace / Path | Entry points today | Notes |
|---|---|---|---|
| Template Inspector | `TemplateInspector\` · `src/Inspector` | `TemplateInspector::inspect($pptx, $metadata)` | Returns a schema array. Clean API. |
| AI Generator | `AIGenerator\` · `src/AiGenerator` | `WorksheetGenerator::generate($schemaPath, LessonContext)` | Takes a **file path** to the schema, not an array. Provider is injectable (`AIProviderInterface`). |
| Template Engine | `TemplateEngine\` · `src/TemplateEngine` | `TemplateProcessor` per slide, driven by a loop in `index.php` | Renders in place on a copied `.pptx`. Prints progress with `echo`. |
| Orchestration | `index.php` | Only place that wires the layers | Hard-coded paths under `template/`, loads `.env`, reads `OPENAI_API_KEY`, prints to stdout, exits 1 on error. Cannot be reused. |

The layers themselves are reasonably decoupled. The problems are in how they are wired and in side effects inside the library code.

### Test baseline

The five scripts in `tests/` are plain PHP scripts (not PHPUnit). All five pass on PHP 8.3.6 from the project root.

---

## 3. Problems to Fix Before the Library Can Be Used

These block or degrade use from another project. Items marked **verified** were reproduced.

1. **Fatal error when loaded from another working directory (verified).** `src/TemplateEngine/Shape.php` line 8 has `require 'vendor/autoload.php';`. A relative path resolves against the caller's working directory, so any consumer outside this repo gets `Failed opening required 'vendor/autoload.php'`. Remove the line. Composer's autoloader already handles loading.
2. **Library writes to stdout.** `TemplateProcessor` contains about 21 `echo` statements (progress and `Warning:` lines). A library must not print. Replace them with collected warnings (returned in the result) and an optional PSR-3 logger.
3. **Hard-coded paths and `.env` loading in the orchestration.** `index.php` assumes `template/input`, `template/schema`, etc., and loads `.env`. The library must accept all paths from the caller. Only the CLI may read `.env`.
4. **Icons are an external dependency (OpenMoji).** `assets/icons/` (about 23 MB) comes from the OpenMoji library and is intentionally untracked: `.gitignore` keeps it out of git. The package does not ship it. `lookup:` therefore needs an icon directory supplied by the consumer (`iconsPath`), with `assets/icons` as the default when present. A missing directory is logged as a warning and `lookup:` directives resolve to warnings, not fatal errors.
5. **Documented directives that the engine does not implement.** See the matrix in section 8: `asset:`, `image:`, and `ignore`. Today `asset:` is put in the schema as a string but never bound. `ignore` is not skipped at render time, so bindings inside an ignored group still run.
6. **Slide count is not enforced in code.** The prompt tells the model that `slides` must have `requirements.slides` entries, but `ResponseValidator` does not check it. The render loop silently pads missing slides with `[]`.
7. **Inconsistent exception types.** `TemplateInspector\OpenXMLPackage` throws `RuntimeException`; `TemplateEngine\OpenXMLPackage` throws `Exception`. The library needs one base exception so callers can catch it.
8. **Undeclared property.** `TemplateEngine\Slide` declares `$dom` but uses `$this->document` (a dynamic property). It works today, but dynamic properties are deprecated from PHP 8.2 and it should be declared.
9. **Duplicate class names across namespaces.** `Slide`, `Shape`, and `OpenXMLPackage` exist in both `TemplateInspector` and `TemplateEngine`. This is legal, but confusing for consumers. Keep the namespaces (the tests already use them) and document which is which. Rename only in a later major version.
10. **Unverified default model.** `OpenAIProvider` defaults to `gpt-6.1-terra`. Confirm this name, or make the model a required argument (section 12, question 3).

---

## 4. Package Definition (`composer.json`)

The file exists but is untracked. Target definition:

```json
{
    "name": "<vendor>/teachcraft-worksheet-engine",
    "type": "library",
    "description": "TeachCraft Worksheet Generation Engine: inspect .pptx templates, generate structured content with an AI provider, and render worksheets.",
    "license": "proprietary",
    "require": {
        "php": "^8.1",
        "ext-dom": "*",
        "ext-zip": "*",
        "ext-json": "*",
        "openai-php/client": "^0.20.1",
        "symfony/http-client": "^7.4",
        "nyholm/psr7": "^1.8"
    },
    "require-dev": {
        "phpunit/phpunit": "^11.0"
    },
    "suggest": {
        "ext-mbstring": "Better Unicode handling in OpenMojiResolver"
    },
    "autoload": {
        "psr-4": {
            "TeachCraft\\Engine\\": "src/Engine/",
            "TemplateInspector\\": "src/Inspector/",
            "AIGenerator\\": "src/AiGenerator/",
            "TemplateEngine\\": "src/TemplateEngine/"
        }
    },
    "autoload-dev": {
        "psr-4": { "TeachCraft\\Engine\\Tests\\": "tests/" }
    }
}
```

Notes:

- **PHP 8.1+** is required by the code already (backed enums in `DirectiveType`, `array_is_list`, `mixed`, constructor property promotion).
- **`vlucas/phpdotenv` is removed** from the library. Only the CLI needs it.
- **`openai-php/client`** stays a hard requirement for now because `OpenAIProvider` is bundled. A later split into a separate `-openai` package is possible (section 12 covers the decision).
- **`symfony/http-client` and `nyholm/psr7`** are the PSR-18 and PSR-7 pieces that `openai-php/client` needs for transport. Verify during implementation whether they are required directly or only transitively.
- **Distribution.** `.gitattributes` uses `export-ignore` for `cli/`, `template/`, `tests/`, `docs/`, `index.php`, `.env*`, and `phpunit.xml.dist`, so consumers receive only the library.
- **Icons.** Not part of the package. OpenMoji is provided by the consumer. The engine takes an `iconsPath` (section 5.4). `lookup:` needs it only when the template uses lookup directives.
- **Authors field.** The current `composer.json` has a personal email in `authors`. Remove it before publishing anywhere public, and keep it out of any request to external services.

---

## 5. Public API

### 5.1 Facade: `TeachCraft\Engine\WorksheetEngine`

The single class most consumers use. It writes files only where the request says to.

```php
use TeachCraft\Engine\WorksheetEngine;
use TeachCraft\Engine\WorksheetRequest;
use AIGenerator\OpenAIProvider;

$engine = new WorksheetEngine(
    provider: new OpenAIProvider(apiKey: $apiKey, model: 'MODEL_NAME'),
    iconsPath: null,          // null = assets/icons (OpenMoji, untracked)
    logger: null,             // optional PSR-3 logger
);

$result = $engine->build(new WorksheetRequest(
    templatePath: '/abs/path/template.pptx',
    metadataPath: '/abs/path/metadata.json',   // or metadata: array
    lesson: [                                  // or lessonPath: '/abs/path/lesson.json'
        'lesson'  => ['language' => 'English', 'cefr' => 'A1', 'topic' => 'Present Simple'],
        'teacher' => ['instructions' => 'Use vocabulary for habits.'],
    ],
    outputPath: '/abs/path/out/worksheet.pptx',
    workDir: '/abs/path/out/work',             // optional: schema.json and content.json are written here
));

$result->outputPath;      // string: written .pptx
$result->schema;          // array: Inspector output
$result->content;         // array: validated AI output
$result->warnings;        // string[]: inspector + render warnings
```

Stage methods are public so a caller can run one stage, cache results, or supply its own content:

| Method | Input | Output | Notes |
|---|---|---|---|
| `inspect(string $templatePath, array\|string $metadata): TemplateSchema` | template path, metadata array or path | schema | Reads the template and writes nothing (unless `workDir` is set). |
| `generate(TemplateSchema $schema, LessonInput $lesson): array` | schema | validated content array | Calls the provider. Validates against `output_schema` and the `slides` count. |
| `render(string $templatePath, array $content, string $outputPath): RenderReport` | template, content, destination | report with warnings | Copies the template to `$outputPath` and binds content. Never edits the input file. |
| `build(WorksheetRequest $request): WorksheetResult` | everything | result | Runs `inspect → generate → render`. |

If the request supplies `content`, `build()` skips the provider and goes straight to render. This is used for tests, cached content, and manual edits.

Each stage method must be callable on its own. `build()` composes them and contains no logic of its own.

### 5.2 Value objects

- `WorksheetRequest`: template path, metadata (path or array), lesson (path or array), output path (required), optional work directory, optional pre-generated `content`, and the `strict` flag (section 7.4).
- `TemplateSchema`: wraps the Inspector array (`template`, `requirements`, `output_schema`, `constraints`, `warnings`). Exposes `toArray()` and `toJson()`. The JSON form is the existing `schema.json`.
- `LessonInput`: wraps the `{lesson, teacher}` array, with `fromFile()` and `fromArray()`.
- `WorksheetResult` and `RenderReport`: read-only value objects as shown above.

Value objects are plain read-only classes. Only their `fromFile()` constructors touch the filesystem.

### 5.3 Providers

- `AIGenerator\AIProviderInterface` (existing) stays the contract: `generate(string $systemPrompt, string $userPrompt): string`.
- `OpenAIProvider` takes its configuration through the constructor only (`apiKey`, `model`, `reasoningEffort`). It never reads environment variables or `.env`.
- Consumers can implement their own provider without changing the engine.

### 5.4 Assets

- `TemplateEngine\AssetResolverInterface` (existing) is the contract for `lookup:`.
- `OpenMojiResolver` takes a directory. The facade defaults it to `assets/icons` (untracked, from OpenMoji) and `iconsPath` overrides it.
- Consumers can inject their own resolver.

### 5.5 Logging and warnings

- Nothing in `src/` writes to stdout or stderr.
- Every non-fatal problem (no value for a binding, no asset for a code, unsupported directive, missing repeat item) is:
  1. added to the `warnings` list of the result or report, with the directive name and slide number, and
  2. sent to the optional PSR-3 logger at `warning` level.
- The facade accepts `null` for the logger, which is a no-op.
- The current progress `echo` lines (`Processing ...`, `Bound ...`, `Filled ...`) become `debug`-level log messages.

### 5.6 Errors

One base exception and a few specific subclasses, all extending `RuntimeException` so existing `catch (RuntimeException)` code keeps working:

| Class | Raised when |
|---|---|
| `TeachCraft\Engine\EngineException` | Base class for all engine errors. |
| `ConfigurationException` | Missing provider, invalid paths, or no API key given to a provider that needs one. |
| `InspectionException` | Template cannot be opened, has no slides, or has a directive that cannot be recovered. |
| `GenerationException` | Provider failure, invalid JSON, or output that does not match the schema or slide count. |
| `RenderException` | Template or content cannot be bound or written. |

Warnings are not exceptions. Only conditions that make the output wrong or impossible raise an exception.

### 5.7 Configuration

The library reads nothing from the environment or from files on its own. Everything is passed in through constructors or the request object.

---

## 6. Data Contracts

These formats already exist. This section pins them down as the public contract.

### 6.1 Template metadata (`metadata.json`, input)

```json
{
  "title": "Flashcards",
  "description": "...",
  "instructions": "...",
  "prompt_instructions": "...",
  "constraints": { "elements_per_sheet": 8, "total_elements": 16, "repeat": false }
}
```

`constraints` is optional. The Inspector moves it out of `template` and into the schema's top-level `constraints`.

### 6.2 Lesson input (`lesson.json`, input)

```json
{
  "lesson":  { "language": "English", "cefr": "A1", "topic": "Present Simple", "vocabulary": "Routines" },
  "teacher": { "instructions": "Use vocabulary for habits, routines or hobbies." }
}
```

Both keys are optional; missing keys become empty arrays.

### 6.3 Schema (`schema.json`, Inspector output)

```json
{
  "template":      { "...metadata fields..." },
  "requirements":  { "slides": 3, "<repeat_field>": 8, "<rbind>_per_<repeat>": 4 },
  "output_schema": { "slides": [ { "<field>": "string", "<repeat>": [ { "...": "..." } ] } ] },
  "constraints":   { "...": "..." },
  "warnings":      [ "..." ]
}
```

Field types used in `output_schema`: `"string"`, `"emoji_unicode"` (from `lookup:`), `["string"]` (rbind lists), `[{...}]` (repeat lists).

`requirements` describes the first slide's collection sizes plus the total slide count.

### 6.4 Content (`content.json`, AI output)

```json
{ "slides": [ { "<field>": "value", "<repeat>": [ { "...": "..." } ] } ] }
```

The number of entries in `slides` **must equal** `requirements.slides`. Content holds only values. It never holds coordinates, slide indexes, or formatting. `emoji_unicode` values are uppercase hex code points joined with `-`.

### 6.5 Result (`generated.pptx`)

A copy of the input template with text, pictures, and relationships updated. Nothing else in the package is changed. The input template is never modified.

---

## 7. Pipeline Behaviour

### 7.1 Inspect

1. Open the `.pptx` (must be a valid zip with at least one `ppt/slides/slideN.xml`).
2. For each slide, build its shape tree and collect directives.
3. Build `output_schema`, `requirements`, and `warnings`.
4. Merge metadata and return the `TemplateSchema`.

### 7.2 Generate

1. Build the system and user prompts from the schema and the lesson input (existing `PromptBuilder`).
2. Call the provider once.
3. Decode the JSON. Reject anything that is not a JSON object.
4. Validate against `output_schema` (existing `ResponseValidator`), and **check that the `slides` count equals `requirements.slides`** (new).
5. Return the content. Write `content.json` if `workDir` is set.

### 7.3 Render

1. Copy the input template to the output path, creating directories as needed.
2. Open the copy. For each slide, bind its content and replace the slide XML in the copy.
3. Collect warnings. A missing value for a binding is a warning, not an error.
4. Close the package and return the `RenderReport`.

Render never touches the input template. If rendering fails, the partial output file is removed.

### 7.4 Strict mode

`WorksheetRequest::$strict` (default `false`):

- `false`: warnings are collected and the output is still written.
- `true`: any warning fails the build with `RenderException`, and no output file is left behind.

### 7.5 Idempotence

- The stages are deterministic for the same schema and content.
- Calling `build()` twice with the same request overwrites the output path. It never appends.

---

## 8. Directive Support Matrix

| Directive | Inspector (schema) | Engine (render) | Status / decision |
|---|---|---|---|
| `bind:name` | Yes → `"string"` | Yes | Supported. |
| `repeat:name` | Yes → list of objects, counted in `requirements` | Yes | Supported. |
| `rbind:name` | Yes → `["string"]`, counted per repeat | Yes | Supported. |
| `lookup:name` (`*` = reuse) | Yes → `"emoji_unicode"` | Yes | Supported. Add a check that the code resolves to an asset (warning, or error in strict mode). |
| `ignore` | Yes → skipped | **No** | Fix: skip the whole shape and its children at render time. |
| `asset:name` | Yes → `"string"` | **No** | Undefined. Decide: implement as a text binding, or remove from the schema (section 12, question 5). |
| `image:name` | **No**, not in the schema; Inspector warns | **No**; render leaves the placeholder and warns | Removed from the schema. Reintroduce only together with an image generator. |

DSL names are case-sensitive. Unknown keywords that look like directives produce an Inspector warning, as they do today.

---

## 9. Filesystem and Assets

- **Inputs** are always passed in. The library never assumes a folder layout.
- **Outputs** go only to paths the caller gives (or to `workDir`). The library creates only the parent directories it needs.
- **Temporary files**, if any, use the system temp directory and are removed on exit.
- **Icons** are read from `iconsPath` (default: `assets/icons`, the untracked OpenMoji set). A missing icon is a warning.
- **Media** added to the output package uses names prefixed with `lookup_` (existing behaviour) to avoid clashes with template media.

---

## 10. Milestone 1: External CLI

### 10.1 Scope

An external program that depends on this package through Composer and generates a worksheet from a template and a lesson file. It is a separate project with its own `composer.json`, so the library stays free of CLI concerns.

### 10.2 Commands

```text
teachcraft generate <template.pptx> \
    --metadata <metadata.json> \
    --lesson <lesson.json> \
    --out <worksheet.pptx> \
    [--work-dir <dir>]          # write schema.json and content.json here
    [--content <content.json>]  # skip the AI call and use this content
    [--model <name>]            # overrides TEACHCRAFT_MODEL
    [--strict]                  # any warning fails the build
    [--json]                    # print the result summary as JSON on stdout

teachcraft inspect <template.pptx> --metadata <metadata.json> [--out <schema.json>]
teachcraft render <template.pptx> --content <content.json> --out <worksheet.pptx>
```

`generate` is required for milestone 1. `inspect` and `render` are thin wrappers over the stage methods. They are included because they cost little and make each stage testable from the command line.

### 10.3 Configuration

- The API key comes from `OPENAI_API_KEY` in the environment. The CLI may also read a `.env` file in its own directory. The key is never printed or written to the work directory.
- Model name: `--model`, then `TEACHCRAFT_MODEL`, then a default defined in the CLI.

### 10.4 Output and exit codes

- Progress lines go to stdout. Warnings go to stderr, one per line, prefixed `warning:`.
- Errors go to stderr, prefixed `error:`.
- `--json` prints one JSON object to stdout with `output`, `warnings`, and the paths written, and nothing else on stdout.
- Exit codes: `0` success, `1` engine error (any `EngineException`), `2` usage error (bad or missing arguments).

### 10.5 Acceptance criteria

1. From any working directory, `teachcraft generate` on the sample template in `template/input/` produces a `.pptx` that opens and contains the generated text.
2. The CLI runs with the library installed by Composer from a path repository, not from inside the library's own folder.
3. `teachcraft generate --content <file>` produces the same output as a fresh run that returned that content, and makes no network call.
4. A missing `OPENAI_API_KEY` exits with code `1` and a clear message.
5. The library writes nothing to stdout when run in a test.

---

## 11. Tests

- Keep the five existing scripts working during the refactor. They are the regression baseline.
- Migrate to PHPUnit (`require-dev`) once the API stabilises. Each stage method gets unit tests. `WorksheetEngine::build()` gets an integration test with a fake provider that returns a fixed content file.
- Add tests for: running from another working directory, no stdout output, `ignore` skipping, slide-count enforcement, strict mode, and missing-asset warnings.
- Automated tests never call the OpenAI provider. Use a fake `AIProviderInterface`.

---

## 12. Open Questions

**Decided (implemented in milestone 1):** 1. private GitHub VCS repository; 2. CLI in `cli/`; 3. model is a required argument; 4. `generate`, `inspect` and `render` all available; 5. `asset:` removed; 6. PHP minimum `^8.3.38`; 7. PHPUnit; 8. existing namespaces kept, `TeachCraft\Engine\` added; 9. PDF export out of scope. Icons are an untracked OpenMoji dependency (section 3, item 4).

The remaining items below are kept for reference.

1. **Distribution.** Publish to Packagist, use a private VCS repository, or a local path repository for now? *Default: path repository for milestone 1.* Packagist would make the `authors` field public.
2. **CLI location.** A separate sibling project, or a `cli/` folder in this repository with its own `composer.json`? *Default: `cli/` folder in this repository.*
3. **Model.** Should the OpenAI model be a required constructor argument, and what exact model name should the CLI default to? The current default `gpt-6.1-terra` is unverified. *Default: required argument; CLI default is whatever you confirm.*
4. **Milestone 1 commands.** `generate` only, or `generate` plus `inspect` and `render` as described? *Default: all three.*
5. **`asset:` directive.** Implement it as a text binding, or remove it from the Inspector? *Default: remove it from the Inspector and document it as unsupported until needed.* The `image:` directive is removed from the schema for milestone 1 because it needs an image generator.
6. **PHP version.** Is PHP 8.1 the minimum you want? *Default: yes.*
7. **Tests.** Migrate the custom scripts to PHPUnit during this work? *Default: yes.*
8. **Namespaces.** Keep `TemplateInspector\`, `AIGenerator\`, `TemplateEngine\` and add a new `TeachCraft\Engine\` facade namespace? *Default: yes, with no breaking renames.*
9. **PDF export.** The README mentions PDF export, but nothing implements it. Keep it out of scope for milestone 1? *Default: yes.*

---

## 13. Implementation Order

1. Fix the blockers in section 3 (items 1, 2, 4, 6, 8) without changing the public behaviour of the existing classes. Run the five tests after each step.
2. Add the value objects and the `WorksheetEngine` facade (section 5), with the stage methods delegating to the existing classes.
3. Implement the missing directive behaviour (`ignore`, and the `asset:` decision) and the slide-count check.
4. Update `index.php` to use the facade, so the repository's own pipeline becomes the first consumer and proves the API.
5. Add `.gitattributes`, fix `.gitignore`, and clean up `composer.json`.
6. Build the CLI (section 10) as a separate package that requires this one through a path repository.
7. Migrate tests to PHPUnit and add the tests in section 11.
