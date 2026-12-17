<?php

namespace App\Services\Ai\Contracts;

use App\Services\Ai\ValueObjects\LlmResponse;
use App\Services\Ai\ValueObjects\ToolDeclaration;
use App\Services\Ai\ValueObjects\Turn;

interface LlmClient
{
    /**
     * Send a system prompt, a conversation and the available tools to the
     * provider, and return the normalised response.
     *
     * @param  list<Turn>  $turns
     * @param  list<ToolDeclaration>  $tools
     */
    public function chat(string $systemInstruction, array $turns, array $tools): LlmResponse;

    /**
     * A human-readable identifier for the active provider/model, shown in the UI.
     */
    public function describe(): string;

    /**
     * Whether this client has the credentials it needs to serve a request.
     */
    public function isAvailable(): bool;
}
