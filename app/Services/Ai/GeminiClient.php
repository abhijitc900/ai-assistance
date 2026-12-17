<?php

namespace App\Services\Ai;

use App\Services\Ai\Contracts\LlmClient;
use App\Services\Ai\Exceptions\LlmException;
use App\Services\Ai\ValueObjects\LlmResponse;
use App\Services\Ai\ValueObjects\Part;
use App\Services\Ai\ValueObjects\ToolDeclaration;
use App\Services\Ai\ValueObjects\Turn;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

class GeminiClient implements LlmClient
{
    public function __construct(
        private readonly ?string $apiKey,
        private readonly string $model,
        private readonly string $baseUrl,
        private readonly int $timeout,
        private readonly float $temperature,
    ) {}

    public function isAvailable(): bool
    {
        return filled($this->apiKey);
    }

    public function describe(): string
    {
        return "Gemini {$this->model}";
    }

    /**
     * @param  list<Turn>  $turns
     * @param  list<ToolDeclaration>  $tools
     */
    public function chat(string $systemInstruction, array $turns, array $tools): LlmResponse
    {
        if (! $this->isAvailable()) {
            throw new LlmException('GEMINI_API_KEY is not configured.');
        }

        $contents = array_values(array_map(
            fn (Turn $turn): array => [
                'role' => $turn->role->toWireRole(),
                'parts' => array_map(
                    fn (Part $part): array => $part->toGeminiWirePart(),
                    $turn->parts,
                ),
            ],
            $turns,
        ));

        if ($contents === []) {
            throw new LlmException('Refusing to send an empty conversation to Gemini.');
        }

        $payload = [
            'systemInstruction' => [
                'parts' => [['text' => $systemInstruction]],
            ],
            'contents' => $contents,
            'generationConfig' => [
                'temperature' => $this->temperature,
                // Thinking is disabled so function-call parts never require a
                // round-tripped thoughtSignature to be accepted.
                'thinkingConfig' => ['thinkingBudget' => 0],
            ],
        ];

        if ($tools !== []) {
            $payload['tools'] = [[
                'functionDeclarations' => array_map(
                    fn (ToolDeclaration $tool): array => $tool->toGemini(),
                    $tools,
                ),
            ]];
            $payload['toolConfig'] = [
                'functionCallingConfig' => ['mode' => 'AUTO'],
            ];
        }

        $response = $this->http()->post("/models/{$this->model}:generateContent", $payload);

        $body = $response->json();

        if ($response->failed()) {
            throw new LlmException(
                is_array($body) ? $this->extractError($body) : "Gemini request failed with HTTP {$response->status()}.",
                $response->status(),
            );
        }

        if (! is_array($body)) {
            throw new LlmException('Gemini returned a non-JSON response.', $response->status());
        }

        if (isset($body['error'])) {
            throw new LlmException(
                $this->extractError($body),
                $response->status(),
            );
        }

        $parts = $this->extractParts($body);

        if ($parts === []) {
            $finishReason = $body['candidates'][0]['finishReason'] ?? 'unknown';

            throw new LlmException(
                "Gemini returned no usable content (finishReason: {$finishReason}).",
                $response->status(),
            );
        }

        $usage = $body['usageMetadata'] ?? [];

        return new LlmResponse(
            $parts,
            isset($usage['promptTokenCount']) ? (int) $usage['promptTokenCount'] : null,
            isset($usage['candidatesTokenCount']) ? (int) $usage['candidatesTokenCount'] : null,
            $body,
        );
    }

    /**
     * @return list<Part>
     */
    private function extractParts(array $body): array
    {
        $candidate = $body['candidates'][0] ?? null;

        if (! is_array($candidate)) {
            return [];
        }

        $rawParts = $candidate['content']['parts'] ?? [];

        if (! is_array($rawParts)) {
            return [];
        }

        $parts = [];

        foreach ($rawParts as $rawPart) {
            if (! is_array($rawPart)) {
                continue;
            }

            if (isset($rawPart['functionCall']) && is_array($rawPart['functionCall'])) {
                /** @var array<string, mixed> $functionCall */
                $functionCall = $rawPart['functionCall'];
                $args = $functionCall['args'] ?? [];
                $id = isset($functionCall['id']) && is_string($functionCall['id']) ? $functionCall['id'] : null;
                $signature = isset($rawPart['thoughtSignature']) && is_string($rawPart['thoughtSignature'])
                    ? $rawPart['thoughtSignature']
                    : null;

                $parts[] = Part::functionCall(
                    (string) ($functionCall['name'] ?? ''),
                    is_array($args) ? $args : [],
                    $id,
                    $signature,
                );

                continue;
            }

            if (isset($rawPart['text']) && is_string($rawPart['text'])) {
                $parts[] = Part::text($rawPart['text']);
            }
        }

        return $parts;
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function extractError(array $body): string
    {
        $error = $body['error'] ?? null;

        if (! is_array($error)) {
            return 'Gemini request failed.';
        }

        $message = is_string($error['message'] ?? null) ? $error['message'] : 'Gemini request failed.';
        $status = isset($error['status']) ? " (status {$error['status']})" : '';

        return trim("{$message}{$status}");
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl(rtrim($this->baseUrl, '/'))
            ->withHeaders(['x-goog-api-key' => (string) $this->apiKey])
            ->acceptJson()
            ->asJson()
            ->timeout($this->timeout);
    }
}
