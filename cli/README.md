# TeachCraft Worksheet CLI

`teachcraft` is the command-line front end of the TeachCraft Worksheet Engine. It turns a `.pptx` template and a lesson file into a finished worksheet in three stages:

1. **inspect**: read the template and describe the content it needs (`schema.json`).
2. **generate**: ask the AI provider for content that fits that schema (`content.json`).
3. **render**: bind the content to the template and write the worksheet (`.pptx`).

You can run the stages one at a time, or run `generate` on its own, which performs inspect, generate and render in one step.

## Requirements

- PHP 8.3.38 or newer, with the `dom`, `zip` and `json` extensions.
- Composer.
- An OpenAI API key (only for `generate` without `--content`).
- The OpenMoji SVG icons in `assets/icons/` at the repository root (only for templates that use `lookup:` directives). They are not tracked in git; see [Icons](#icons).

## Setup

From the repository root:

```bash
cd cli
composer install
```

This installs the CLI and links it to the engine in the parent folder.

Configure credentials in `cli/.env` (git-ignored), or export them in your shell:

```bash
OPENAI_API_KEY=sk-...
TEACHCRAFT_MODEL=your-model-name
```

Environment variables that are already set take precedence over `cli/.env`.

Check the installation:

```bash
bin/teachcraft --version
bin/teachcraft list
```

The examples below use the sample template in `template/input/`. Run them from the repository root, using the path to the CLI:

```bash
CLI=cli/bin/teachcraft
```

## Quickstart: the three stages

### Stage 1: inspect the template

Find out what the template expects. The schema lists the text fields, the repeated groups, the lookup icons and the number of slides.

```bash
$CLI inspect template/input/template.pptx \
    --metadata template/input/metadata.json \
    --out template/schema/schema.json
```

Expected output:

```text
Schema written: template/schema/schema.json
```

Open `template/schema/schema.json` to see the requirements. Warnings about the template, if any, are printed to stderr. Without `--out`, the schema is printed on stdout instead.

### Stage 2: generate the content

This stage calls the AI provider. It needs `OPENAI_API_KEY` and a model, given by `--model` or `TEACHCRAFT_MODEL`. The lesson file describes the topic, level and teacher instructions.

```bash
$CLI generate template/input/template.pptx \
    --metadata template/input/metadata.json \
    --lesson template/input/lesson.json \
    --out template/result/generated.pptx \
    --schema-out template/schema/schema.json \
    --content-out template/content/content.json
```

This writes the content to `template/content/content.json` and the worksheet to `template/result/generated.pptx`. The command also runs inspection internally, so `--schema-out` saves a copy of the schema it used.

Review the content file before you render it. You can edit it by hand.

### Stage 3: render the worksheet

Bind a content file to the template. This stage makes no AI call, so it is fast, free, and repeatable.

```bash
$CLI render template/input/template.pptx \
    --content template/content/content.json \
    --out template/result/generated.pptx
```

Expected output:

```text
Worksheet generated: template/result/generated.pptx (1 slides)
```

Open the `.pptx` in PowerPoint, LibreOffice or Google Slides. Export it to PDF from there if you need a printable file. PDF export is not built into the CLI.

## One-step generation

When you do not need the intermediate files, run all three stages in one command:

```bash
$CLI generate template/input/template.pptx \
    --metadata template/input/metadata.json \
    --lesson template/input/lesson.json \
    --out template/result/generated.pptx
```

## Reusing content without the AI

If you already have a `content.json` (from an earlier run, or edited by hand), `generate` can skip the AI call and use it. No API key is needed:

```bash
$CLI generate template/input/template.pptx \
    --metadata template/input/metadata.json \
    --lesson template/input/lesson.json \
    --content template/content/content.json \
    --out template/result/generated.pptx
```

This is the same as `render`, but it also checks the content against the template before rendering.

## Options worth knowing

| Option | Commands | Purpose |
|---|---|---|
| `--model` | generate | Overrides `TEACHCRAFT_MODEL` for this run. |
| `--strict` | generate | Fails the build if any warning is produced, and deletes the output file. |
| `--json` | generate | Prints a JSON summary (output path, slide count, warnings) on stdout. |
| `--schema-out`, `--content-out` | generate | Also save the schema and content JSON. |
| `--content` | generate | Uses an existing content file and skips the AI call. |
| `-v`, `-vv`, `-vvv` | all | Standard Symfony Console verbosity flags. |

Run `$CLI <command> --help` for the full list.

## Warnings

Warnings do not stop a build. They are printed to stderr with a `warning:` prefix, for example when a placeholder has no value in the content, or a `lookup:` icon is missing. Use `--strict` in automated runs so that warnings fail the build instead of being overlooked.

## Exit codes

| Code | Meaning |
|---|---|
| `0` | Success. |
| `1` | Engine error: missing file, invalid content, provider failure, or a rejected strict build. |
| `2` | Usage error: a required option is missing or the command is unknown. |

Errors are printed to stderr with an `error:` or `usage error:` prefix.

## Icons

`lookup:` directives show OpenMoji icons, named by their Unicode code point (for example `1F6D2` for the shopping cart). The engine reads them from `assets/icons/` at the repository root. The folder is not tracked in git, so add the OpenMoji SVGs there yourself. If the folder is missing, the build still runs, and each `lookup:` directive produces a warning.

## Troubleshooting

- **`OPENAI_API_KEY is not set`**: add the key to `cli/.env` or export it. `render` and `inspect` never need it.
- **`No model given`**: add `TEACHCRAFT_MODEL` to `cli/.env`, or pass `--model`.
- **`Template not found`** or **`Metadata not found`**: the paths are relative to the directory you run the command from. Run from the repository root, or use absolute paths.
- **`The AI provider returned N slides, but the template requires M`**: the model did not follow the slide count. Run `generate` again.
- **Icons do not appear**: check that `assets/icons/` exists and contains the SVG files named by code point.
