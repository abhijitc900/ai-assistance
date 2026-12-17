<?php

namespace App\Services\Ai\ValueObjects;

/**
 * A tool as advertised to the provider. Schemas are declared once, in the
 * Gemini dialect, and translated for other providers by the client.
 */
final class ToolDeclaration
{
    /**
     * @param  array<string, mixed>  $parameters
     */
    public function __construct(
        public readonly string $name,
        public readonly string $description,
        public readonly array $parameters,
        public readonly bool $mutates = false,
    ) {}

    /**
     * @param  array<string, mixed>  $parameters
     */
    public static function make(
        string $name,
        string $description,
        array $parameters = [],
        bool $mutates = false,
    ): self {
        return new self($name, $description, $parameters, $mutates);
    }

    /**
     * Render in the Gemini `functionDeclarations` dialect.
     *
     * @return array<string, mixed>
     */
    public function toGemini(): array
    {
        return [
            'name' => $this->name,
            'description' => $this->description,
            'parameters' => $this->parameters === [] ? new \stdClass : $this->parameters,
        ];
    }

    /**
     * Render in the Ollama / OpenAI dialect, which expects no top-level "type".
     *
     * @return array<string, mixed>
     */
    public function toOllama(): array
    {
        $parameters = $this->parameters;
        unset($parameters['type']);

        return [
            'type' => 'function',
            'function' => [
                'name' => $this->name,
                'description' => $this->description,
                'parameters' => $parameters === [] ? new \stdClass : $parameters,
            ],
        ];
    }
}
