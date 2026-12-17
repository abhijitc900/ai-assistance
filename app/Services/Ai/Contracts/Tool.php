<?php

namespace App\Services\Ai\Contracts;

use App\Services\Ai\Exceptions\ToolException;
use App\Services\Ai\ValueObjects\ToolDeclaration;

interface Tool
{
    /**
     * The tool name the model must use to invoke this capability.
     */
    public function name(): string;

    /**
     * Prompt-facing explanation. Be explicit about format expectations: this
     * text is the only thing the model knows about the tool's contract.
     */
    public function description(): string;

    /**
     * JSON Schema for the tool arguments, in the Gemini dialect.
     *
     * @return array<string, mixed>
     */
    public function parameters(): array;

    /**
     * Whether this tool writes to the database. Mutating tools are never
     * executed without an explicit human confirmation.
     */
    public function mutates(): bool;

    /**
     * Validate and normalise raw model-supplied arguments.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     *
     * @throws ToolException
     */
    public function normalise(array $arguments): array;

    /**
     * Optional database-aware checks that run after normalise() and before the
     * arguments are staged for approval, so the model is told about a doomed
     * request instead of asking a human to approve it.
     *
     * Kept separate from normalise() so that normalisation stays pure and the
     * staged arguments remain replayable JSON.
     *
     * @param  array<string, mixed>  $arguments
     *
     * @throws ToolException
     */
    public function preflight(array $arguments): void;

    /**
     * Execute the tool. Only ever called for non-mutating tools automatically,
     * or for mutating tools after a confirmed approval.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     *
     * @throws ToolException
     */
    public function handle(array $arguments): array;

    /**
     * A short, human-readable preview used on the confirmation card.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function preview(array $arguments): string;

    /**
     * Advertised to the model.
     */
    public function declaration(): ToolDeclaration;
}
