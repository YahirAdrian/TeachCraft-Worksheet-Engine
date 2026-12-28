<?php

namespace TeachCraft\Engine;

use InvalidArgumentException;
use JsonException;

/**
 * The schema produced by inspecting a template: what content the template expects.
 */
final class TemplateSchema
{
    /**
     * @param array $data Decoded schema with `template`, `requirements` and `output_schema` keys
     */
    public function __construct(private array $data)
    {
        foreach (['template', 'requirements', 'output_schema'] as $key) {
            if (!array_key_exists($key, $data)) {
                throw new InvalidArgumentException("The schema is missing the required key '{$key}'.");
            }
        }
    }

    public function toArray(): array
    {
        return $this->data;
    }

    /**
     * @throws JsonException
     */
    public function toJson(): string
    {
        return json_encode($this->data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /**
     * @return string[] Warnings found while inspecting the template
     */
    public function getWarnings(): array
    {
        return $this->data['warnings'] ?? [];
    }
}
