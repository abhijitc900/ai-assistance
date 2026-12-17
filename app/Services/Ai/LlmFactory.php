<?php

namespace App\Services\Ai;

use App\Services\Ai\Contracts\LlmClient;
use App\Services\Ai\Exceptions\LlmException;

class LlmFactory
{
    public function make(): LlmClient
    {
        $driver = (string) config('ai.driver', 'gemini');

        if ($driver === 'ollama') {
            return $this->ollama();
        }

        $gemini = $this->gemini();

        if ($gemini->isAvailable()) {
            return $gemini;
        }

        if (config('ai.fallback_to_ollama', true)) {
            return $this->ollama();
        }

        throw new LlmException(
            'No LLM provider is configured. Set GEMINI_API_KEY, or switch LLM_DRIVER to ollama.'
        );
    }

    public function gemini(): GeminiClient
    {
        return new GeminiClient(
            apiKey: config('ai.gemini.key'),
            model: (string) config('ai.gemini.model', 'gemini-2.5-flash'),
            baseUrl: (string) config('ai.gemini.base_url'),
            timeout: (int) config('ai.gemini.timeout', 60),
            temperature: (float) config('ai.temperature', 0.2),
        );
    }

    public function ollama(): OllamaClient
    {
        return new OllamaClient(
            baseUrl: (string) config('ai.ollama.base_url'),
            model: (string) config('ai.ollama.model', 'gemma4'),
            timeout: (int) config('ai.ollama.timeout', 120),
            temperature: (float) config('ai.temperature', 0.2),
        );
    }

    /**
     * Report provider health for the admin UI, without throwing.
     *
     * @return array{driver: string, model: string, configured: bool, detail: string}
     */
    public function status(): array
    {
        $geminiKey = (string) config('ai.gemini.key', '');

        if ($geminiKey === '') {
            return [
                'driver' => 'ollama',
                'model' => (string) config('ai.ollama.model', 'gemma4'),
                'configured' => true,
                'detail' => 'No GEMINI_API_KEY set — using the local Ollama model.',
            ];
        }

        return [
            'driver' => 'gemini',
            'model' => (string) config('ai.gemini.model', 'gemini-2.5-flash'),
            'configured' => true,
            'detail' => 'Using the Gemini API.',
        ];
    }
}
