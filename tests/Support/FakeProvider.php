<?php

namespace TeachCraft\Engine\Tests\Support;

use AIGenerator\AIProviderInterface;

/**
 * Returns a fixed response and counts how often it was called.
 */
final class FakeProvider implements AIProviderInterface
{
    public int $calls = 0;

    public function __construct(private string $response)
    {
    }

    public function generate(string $systemPrompt, string $userPrompt): string
    {
        $this->calls++;

        return $this->response;
    }
}
