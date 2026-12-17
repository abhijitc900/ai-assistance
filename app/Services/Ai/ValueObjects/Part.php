<?php

namespace App\Services\Ai\ValueObjects;

/**
 * A single content part exchanged with a provider. Parts are the atomic unit of
 * a conversation turn: plain text, a function call, or a function result.
 */
final class Part
{
    /**
     * @param  array<string, mixed>|null  $functionCall
     * @param  array<string, mixed>|null  $functionResponse
     */
    private function __construct(
        public readonly ?string $text,
        public readonly ?array $functionCall,
        public readonly ?array $functionResponse,
        public readonly ?string $thoughtSignature,
    ) {}

    public static function text(string $text): self
    {
        return new self($text, null, null, null);
    }

    /**
     * @param  array<string, mixed>  $args
     */
    public static function functionCall(string $name, array $args, ?string $id = null, ?string $thoughtSignature = null): self
    {
        $functionCall = ['name' => $name, 'args' => $args];

        if ($id !== null) {
            $functionCall['id'] = $id;
        }

        return new self(null, $functionCall, null, $thoughtSignature);
    }

    /**
     * @param  array<string, mixed>  $result
     */
    public static function functionResponse(string $name, array $result, ?string $id = null): self
    {
        $functionResponse = ['name' => $name, 'response' => ['result' => $result]];

        if ($id !== null) {
            $functionResponse['id'] = $id;
        }

        return new self(null, null, $functionResponse, null);
    }

    public function isFunctionCall(): bool
    {
        return $this->functionCall !== null;
    }

    public function isFunctionResponse(): bool
    {
        return $this->functionResponse !== null;
    }

    public function functionCallName(): ?string
    {
        return $this->functionCall['name'] ?? null;
    }

    /**
     * @return array<string, mixed>
     */
    public function functionCallArgs(): array
    {
        return $this->functionCall['args'] ?? [];
    }

    public function functionCallId(): ?string
    {
        $id = $this->functionCall['id'] ?? null;

        return is_string($id) && $id !== '' ? $id : null;
    }

    public function functionResponseName(): ?string
    {
        return $this->functionResponse['name'] ?? null;
    }

    /**
     * Convert to the Gemini `parts` wire format.
     *
     * @return array<string, mixed>
     */
    /**
     * The canonical provider shape, using plain arrays throughout.
     *
     * This is also the shape persisted to the `chat_messages.parts` column, so
     * it must stay lossless and round-trip through {@see self::fromArray()}.
     *
     * @return array<string, mixed>
     */
    public function toGeminiPart(): array
    {
        if ($this->functionCall !== null) {
            $part = ['functionCall' => $this->functionCall];

            if ($this->thoughtSignature !== null) {
                $part['thoughtSignature'] = $this->thoughtSignature;
            }

            return $part;
        }

        if ($this->functionResponse !== null) {
            return ['functionResponse' => $this->functionResponse];
        }

        return ['text' => (string) $this->text];
    }

    /**
     * The shape to hand to `json_encode` when talking to Gemini.
     *
     * Gemini models `functionCall.args` and `functionResponse.response` as
     * protobuf Structs, so they must serialise as JSON objects. PHP encodes an
     * empty array as `[]`, which the API rejects with INVALID_ARGUMENT
     * ("Proto field is not repeating"), so those two envelopes are cast here.
     * Nested lists inside the arguments stay lists.
     *
     * @return array<string, mixed>
     */
    public function toGeminiWirePart(): array
    {
        if ($this->functionCall !== null) {
            $call = $this->functionCall;

            if (array_key_exists('args', $call)) {
                $call['args'] = (object) $call['args'];
            }

            return ['functionCall' => $call] + ($this->thoughtSignature !== null
                ? ['thoughtSignature' => $this->thoughtSignature]
                : []);
        }

        if ($this->functionResponse !== null) {
            $response = $this->functionResponse;

            if (array_key_exists('response', $response)) {
                $response['response'] = (object) $response['response'];
            }

            return ['functionResponse' => $response];
        }

        return ['text' => (string) $this->text];
    }

    /**
     * Convert to the Ollama / OpenAI-style wire format.
     *
     * @return array<string, mixed>
     */
    public function toOllamaPart(): array
    {
        if ($this->functionCall !== null) {
            $call = [
                'name' => $this->functionCallName(),
                'arguments' => $this->functionCallArgs(),
            ];

            if (($id = $this->functionCallId()) !== null) {
                $call['id'] = $id;
            }

            return ['tool_calls' => [['function' => $call]]];
        }

        if ($this->functionResponse !== null) {
            return [
                'tool_name' => $this->functionResponseName(),
                'tool_response' => $this->functionResponse['response']['result'] ?? [],
            ];
        }

        return ['text' => (string) $this->text];
    }

    /**
     * Rebuild a part previously persisted in the `parts` column.
     *
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        if (isset($data['functionCall']) && is_array($data['functionCall'])) {
            /** @var array<string, mixed> $functionCall */
            $functionCall = $data['functionCall'];
            $args = $functionCall['args'] ?? [];
            $id = isset($functionCall['id']) && is_string($functionCall['id']) ? $functionCall['id'] : null;
            $signature = isset($data['thoughtSignature']) && is_string($data['thoughtSignature'])
                ? $data['thoughtSignature']
                : null;

            return self::functionCall(
                (string) ($functionCall['name'] ?? ''),
                is_array($args) ? $args : (array) $args,
                $id,
                $signature,
            );
        }

        if (isset($data['functionResponse']) && is_array($data['functionResponse'])) {
            /** @var array<string, mixed> $functionResponse */
            $functionResponse = $data['functionResponse'];
            $id = isset($functionResponse['id']) && is_string($functionResponse['id']) ? $functionResponse['id'] : null;
            $result = $functionResponse['response']['result'] ?? [];

            return self::functionResponse(
                (string) ($functionResponse['name'] ?? ''),
                is_array($result) ? $result : (array) $result,
                $id,
            );
        }

        return self::text((string) ($data['text'] ?? ''));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->toGeminiPart();
    }
}
