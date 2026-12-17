<?php

namespace App\Services\Ai\ValueObjects;

use App\Enums\ChatRole;

/**
 * One conversation turn, addressed to a provider.
 */
final class Turn
{
    /**
     * @param  list<Part>  $parts
     */
    public function __construct(
        public readonly ChatRole $role,
        public readonly array $parts,
    ) {}

    /**
     * @param  list<Part>  $parts
     */
    public static function of(ChatRole $role, array $parts): self
    {
        return new self($role, $parts);
    }

    public static function userText(string $text): self
    {
        return new self(ChatRole::User, [Part::text($text)]);
    }

    /**
     * @param  list<Part>  $parts
     */
    public static function modelParts(array $parts): self
    {
        return new self(ChatRole::Model, $parts);
    }

    public function concatenatedText(): string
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
    public function functionCallParts(): array
    {
        return array_values(array_filter($this->parts, fn (Part $part): bool => $part->isFunctionCall()));
    }

    public function hasFunctionCall(): bool
    {
        return $this->functionCallParts() !== [];
    }
}
