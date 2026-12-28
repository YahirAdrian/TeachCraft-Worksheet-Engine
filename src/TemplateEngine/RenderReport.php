<?php

namespace TemplateEngine;

/**
 * Outcome of rendering content into a template copy.
 */
final class RenderReport
{
    /**
     * @param string[] $warnings Non-fatal problems, each prefixed with its slide number
     */
    public function __construct(
        public readonly string $outputPath,
        public readonly int $slideCount,
        public readonly array $warnings,
    ) {
    }
}
