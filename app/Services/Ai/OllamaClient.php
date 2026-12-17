<?php

namespace App\Services\Ai;

use App\Services\Ai\Contracts\LlmClient;
use App\Services\Ai\Exceptions\LlmException;
use App\Services\Ai\ValueObjects\LlmResponse;
use App\Services\Ai\ValueObjects\Part;
use App\Services\Ai\ValueObjects\ToolDeclaration;
use App\Services\Ai\ValueObjects\Turn;
use Illuminate\Support\Facades\Http;

/**
 * Local fallback provider backed by Ollama's native chat endpoint.
 *
 * Supports tools, but local models are materially weaker at multi-field
 * extraction than Gemini, so argument validation in the Tool layer matters more
 * here than it does for the primary provider.
 */
class OllamaClient implements LlmClient
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly string $model,
        private readonly int $timeout,
        private readonly float $temperature,
    ) {}

    public function isAvailable(): bool
    {
        return filled($this->baseUrl) && filled($this->model);
    }

    public function describe(): string
    {
        return "Ollama {$this->model}";
    }

    /**
     * @param  list<Turn>  $turns
     * @param  list<ToolDeclaration>  $tools
     */
    public function chat(string $systemInstruction, array $turns, array $tools): LlmResponse
    {
        $messages = [[
            'role' => 'system',
            'content' => $systemInstruction,
        ]];

        foreach ($turns as $turn) {
            if ($turn->role->toWireRole() === 'user' && $this->hasFunctionResponse($turn)) {
                foreach ($turn->parts as $part) {
                    $messages[] = array_merge(
                        ['role' => 'tool'],
                        $part->toOllamaPart(),
                    );
                }

                continue;
            }

            $messages[] = [
                'role' => $turn->role->toWireRole(),
                'content' => $turn->concatenatedText(),
            ];

            foreach ($turn->functionCallParts() as $part) {
                $messages[] = array_merge(
                    ['role' => 'assistant'],
                    $part->toOllamaPart(),
                );
            }
        }

        $payload = [
            'model' => $this->model,
            'messages' => $messages,
            'stream' => false,
            'options' => ['temperature' => $this->temperature],
        ];

        if ($tools !== []) {
            $payload['tools'] = array_map(
                fn (ToolDeclaration $tool): array => $tool->toOllama(),
                $tools,
            );
        }

        $response = Http::baseUrl(rtrim($this->baseUrl, '/'))
            ->acceptJson()
            ->asJson()
            ->timeout($this->timeout)
            ->post('/api/chat', $payload);

        $body = $response->json();

        if ($response->failed()) {
            throw new LlmException(
                "Ollama request failed with HTTP {$response->status()}. Is the Ollama server running at {$this->baseUrl}?",
                $response->status(),
            );
        }

        if (! is_array($body)) {
            throw new LlmException('Ollama returned a non-JSON response.', $response->status());
        }

        if (isset($body['error'])) {
            throw new LlmException(
                is_string($body['error']) ? $body['error'] : 'Ollama request failed.',
                $response->status(),
            );
        }

        $parts = [];
        $message = $body['message'] ?? [];

        if (is_array($message)) {
            if (isset($message['content']) && is_string($message['content']) && trim($message['content']) !== '') {
                $parts[] = Part::text($message['content']);
            }

            foreach ($message['tool_calls'] ?? [] as $index => $toolCall) {
                $function = is_array($toolCall) ? ($toolCall['function'] ?? null) : null;

                if (! is_array($function)) {
                    continue;
                }

                $arguments = $function['arguments'] ?? [];
                $id = isset($toolCall['id']) && is_string($toolCall['id']) ? $toolCall['id'] : "call_{$index}";

                $parts[] = Part::functionCall(
                    (string) ($function['name'] ?? ''),
                    is_array($arguments) ? $arguments : [],
                    $id,
                );
            }
        }

        if ($parts === []) {
            throw new LlmException('Ollama returned no usable content.', $response->status());
        }

        return new LlmResponse(
            $parts,
            isset($body['prompt_eval_count']) ? (int) $body['prompt_eval_count'] : null,
            isset($body['eval_count']) ? (int) $body['eval_count'] : null,
            $body,
        );
    }

    /**
     * @param  list<Part>  $parts
     */
    private function hasFunctionResponse(Turn $turn): bool
    {
        foreach ($turn->parts as $part) {
            if ($part->isFunctionResponse()) {
                return true;
            }
        }

        return false;
    }
}
