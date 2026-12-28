<?php

namespace TeachCraft\Engine;

/**
 * The outputs of a successful build.
 */
final class WorksheetResult
{
    /**
     * @param string[] $warnings Inspector and render warnings, in that order
     */
    public function __construct(
        public readonly string $outputPath,
        public readonly int $slideCount,
        public readonly TemplateSchema $schema,
        public readonly array $content,
        public readonly array $warnings,
        public readonly ?string $schemaPath = null,
        public readonly ?string $contentPath = null,
    ) {
    }
}
