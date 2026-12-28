<?php

namespace AIGenerator;

use RuntimeException;

/**
 * Orchestrates worksheet content generation: loads the template schema and
 * the lesson context, builds the prompts, delegates to an AI provider, and
 * validates the returned response against the output schema.
 */
final class WorksheetGenerator
{
    public function __construct(
        private SchemaLoader $schemaLoader,
        private PromptBuilder $promptBuilder,
        private ?AIProviderInterface $provider,
        private ResponseValidator $validator,
    ) {
    }

    /**
     * Generate worksheet content for a template schema file and lesson.
     *
     * @param string $schemaPath Path to the template schema.json
     * @param LessonContext $context The teacher-supplied lesson inputs
     * @return array The validated worksheet content
     * @throws RuntimeException If generation or validation fails
     */
    public function generate(string $schemaPath, LessonContext $context): array
    {
        return $this->generateFromSchema($this->schemaLoader->load($schemaPath), $context);
    }

    /**
     * Generate worksheet content for an in-memory template schema.
     *
     * @param array $schema The decoded schema (template, requirements, output_schema)
     * @param LessonContext $context The teacher-supplied lesson inputs
     * @return array The validated worksheet content
     * @throws RuntimeException If generation or validation fails
     */
    public function generateFromSchema(array $schema, LessonContext $context): array
    {
        foreach (['template', 'requirements', 'output_schema'] as $key) {
            if (!array_key_exists($key, $schema)) {
                throw new RuntimeException("The schema is missing the required key '{$key}'.");
            }
        }

        if ($this->provider === null) {
            throw new RuntimeException('No AI provider is configured for content generation.');
        }

        $systemPrompt = $this->promptBuilder->buildSystemPrompt();
        $userPrompt = $this->promptBuilder->buildUserPrompt($schema, $context);

        $output = $this->provider->generate($systemPrompt, $userPrompt);

        try {
            $data = json_decode($output, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new RuntimeException('The AI provider returned invalid JSON.', 0, $e);
        }

        if (!is_array($data)) {
            throw new RuntimeException('The AI provider did not return a JSON object.');
        }

        $this->validateContent($data, $schema);

        return $data;
    }

    /**
     * Check content against the schema's output_schema and slide requirement.
     *
     * @throws RuntimeException If the content does not match the schema
     */
    public function validateContent(array $data, array $schema): void
    {
        $this->validator->validate($data, $schema['output_schema']);
        $this->assertSlideCount($data, $schema['requirements']);
    }

    private function assertSlideCount(array $data, array $requirements): void
    {
        if (!isset($requirements['slides'])) {
            return;
        }

        $actual = is_array($data['slides'] ?? null) ? count($data['slides']) : 0;
        $expected = (int) $requirements['slides'];

        if ($actual !== $expected) {
            throw new RuntimeException(
                "The AI provider returned {$actual} slides, but the template requires {$expected}."
            );
        }
    }
}
