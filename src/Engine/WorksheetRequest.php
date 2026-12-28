<?php

namespace TeachCraft\Engine;

use TeachCraft\Engine\Exceptions\ConfigurationException;

/**
 * Everything needed to build one worksheet.
 *
 * Provide exactly one of `metadataPath` or `metadata`, and at most one of
 * `lessonPath` or `lesson` (both may be omitted for an empty lesson).
 * When `content` is supplied, the AI provider is not called.
 */
final class WorksheetRequest
{
    /**
     * @param array|null $metadata Template metadata (title, description, instructions, prompt_instructions, constraints)
     * @param array|null $lesson Lesson input with `lesson` and `teacher` keys
     * @param array|null $content Pre-generated content with a top-level `slides` array
     * @param string|null $schemaOutPath If set, the schema JSON is written here
     * @param string|null $contentOutPath If set, the content JSON is written here
     * @param bool $strict If true, any warning fails the build and no output file is kept
     */
    public function __construct(
        public readonly string $templatePath,
        public readonly string $outputPath,
        public readonly ?string $metadataPath = null,
        public readonly ?array $metadata = null,
        public readonly ?string $lessonPath = null,
        public readonly ?array $lesson = null,
        public readonly ?array $content = null,
        public readonly ?string $schemaOutPath = null,
        public readonly ?string $contentOutPath = null,
        public readonly bool $strict = false,
    ) {
        if (($metadataPath === null) === ($metadata === null)) {
            throw new ConfigurationException('Provide exactly one of metadataPath or metadata.');
        }

        if ($lessonPath !== null && $lesson !== null) {
            throw new ConfigurationException('Provide at most one of lessonPath or lesson.');
        }
    }
}
