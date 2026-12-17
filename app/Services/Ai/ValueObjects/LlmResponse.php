<?php

namespace App\Services\Ai\ValueObjects;

/**
 * The normalised result of one provider call, regardless of vendor.
 */
final class LlmResponse
{
    /**
     * @param  list<Part>  $parts
     * @param  array<string, mixed>|null  $raw
     */
    public function __construct(
        public readonly array $parts,
        public readonly ?int $inputTokens = null,
        public readonly ?int $outputTokens = null,
        public readonly ?array $raw = null,
    ) {}

    public function text(): string
    {
        $chunks = [];

        foreach ($this->parts as $part) {
            if ($part->text !== null && $part->text !== '') {
                $chunks[] = $part->text;
            }
        }

        return trim(implode('', $chunks));
    }

    /**
     * @return list<Part>
     */
    public function functionCalls(): array
    {
        return array_values(array_filter($this->parts, fn (Part $part): bool => $part->isFunctionCall()));
    }

    public function hasFunctionCalls(): bool
    {
        return $this->functionCalls() !== [];
    }
}
