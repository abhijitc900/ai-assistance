<?php

namespace Tests\Unit;

use App\Enums\ChatRole;
use App\Services\Ai\Exceptions\LlmException;
use App\Services\Ai\GeminiClient;
use App\Services\Ai\ValueObjects\Part;
use App\Services\Ai\ValueObjects\ToolDeclaration;
use App\Services\Ai\ValueObjects\Turn;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GeminiClientTest extends TestCase
{
    private function client(?string $key = 'test-key'): GeminiClient
    {
        return new GeminiClient(
            apiKey: $key,
            model: 'gemini-3.5-flash',
            baseUrl: 'https://generativelanguage.googleapis.com/v1beta',
            timeout: 30,
            temperature: 0.2,
        );
    }

    public function test_it_reports_availability_from_the_api_key(): void
    {
        $this->assertTrue($this->client()->isAvailable());
        $this->assertFalse($this->client(null)->isAvailable());
        $this->assertFalse($this->client('')->isAvailable());
    }

    public function test_it_describes_itself_with_the_model_name(): void
    {
        $this->assertSame('Gemini gemini-3.5-flash', $this->client()->describe());
    }

    public function test_it_throws_when_the_api_key_is_missing(): void
    {
        $this->expectException(LlmException::class);
        $this->expectExceptionMessage('GEMINI_API_KEY is not configured');

        $this->client(null)->chat('system', [Turn::userText('hi')], []);
    }

    public function test_it_refuses_to_send_an_empty_conversation(): void
    {
        $this->expectException(LlmException::class);
        $this->expectExceptionMessage('empty conversation');

        $this->client()->chat('system', [], []);
    }

    public function test_it_posts_generate_content_with_the_api_key_header(): void
    {
        Http::fake([
            '*/models/*:generateContent' => Http::response([
                'candidates' => [
                    ['content' => ['parts' => [['text' => 'Hello']]]],
                ],
                'usageMetadata' => ['promptTokenCount' => 12, 'candidatesTokenCount' => 3],
            ]),
        ]);

        $response = $this->client()->chat('You are helpful.', [Turn::userText('hi')], []);

        $this->assertSame('Hello', $response->text());
        $this->assertSame(12, $response->inputTokens);
        $this->assertSame(3, $response->outputTokens);

        Http::assertSent(function (Request $request): bool {
            if (! str_contains($request->url(), '/models/gemini-3.5-flash:generateContent')) {
                return false;
            }

            $this->assertSame('test-key', $request->header('x-goog-api-key')[0]);

            $body = $request->data();

            $this->assertSame([['text' => 'You are helpful.']], $body['systemInstruction']['parts']);
            $this->assertSame([['role' => 'user', 'parts' => [['text' => 'hi']]]], $body['contents']);
            $this->assertSame(0, $body['generationConfig']['thinkingConfig']['thinkingBudget']);

            return true;
        });
    }

    public function test_it_omits_the_tools_block_when_no_tools_are_offered(): void
    {
        Http::fake(['*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => 'ok']]]]]])]);

        $this->client()->chat('system', [Turn::userText('hi')], []);

        Http::assertSent(function (Request $request): bool {
            $body = $request->data();

            $this->assertArrayNotHasKey('tools', $body);
            $this->assertArrayNotHasKey('toolConfig', $body);

            return true;
        });
    }

    public function test_it_advertises_function_declarations_when_tools_are_offered(): void
    {
        Http::fake(['*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => 'ok']]]]]])]);

        $declaration = ToolDeclaration::make(
            'create_student',
            'Create a student',
            ['type' => 'object', 'properties' => ['first_name' => ['type' => 'string']]],
            mutates: true,
        );

        $this->client()->chat('system', [Turn::userText('hi')], [$declaration]);

        Http::assertSent(function (Request $request): bool {
            $body = $request->data();

            $this->assertCount(1, $body['tools']);
            $this->assertSame('create_student', $body['tools'][0]['functionDeclarations'][0]['name']);
            $this->assertSame('Create a student', $body['tools'][0]['functionDeclarations'][0]['description']);
            $this->assertSame('object', $body['tools'][0]['functionDeclarations'][0]['parameters']['type']);
            $this->assertSame('AUTO', $body['toolConfig']['functionCallingConfig']['mode']);

            return true;
        });
    }

    public function test_it_parses_a_function_call_from_the_response(): void
    {
        Http::fake([
            '*' => Http::response([
                'candidates' => [
                    ['content' => ['parts' => [[
                        'functionCall' => [
                            'name' => 'create_student',
                            'args' => ['first_name' => 'Ada', 'last_name' => 'Lovelace'],
                            'id' => 'call_1',
                        ],
                    ]]]],
                ],
            ]),
        ]);

        $response = $this->client()->chat('system', [Turn::userText('add Ada Lovelace')], []);

        $this->assertTrue($response->hasFunctionCalls());
        $this->assertSame('', $response->text());

        $calls = $response->functionCalls();

        $this->assertCount(1, $calls);
        $this->assertSame('create_student', $calls[0]->functionCallName());
        $this->assertSame('Ada', $calls[0]->functionCallArgs()['first_name']);
        $this->assertSame('call_1', $calls[0]->functionCallId());
    }

    /**
     * Gemini 3 returns `thoughtSignature` as a base64 string alongside the call
     * and rejects the follow-up request with INVALID_ARGUMENT when it is not
     * echoed back, so the client has to capture and replay it.
     */
    public function test_it_parses_and_replays_the_thought_signature(): void
    {
        Http::fake([
            '*' => Http::response([
                'candidates' => [
                    ['content' => ['parts' => [[
                        'functionCall' => ['name' => 'get_dashboard_stats', 'args' => [], 'id' => 'call_860414'],
                        'thoughtSignature' => 'ErMDCrADAWkUfRNZUqdM',
                    ]]]],
                ],
            ]),
        ]);

        $response = $this->client()->chat('system', [Turn::userText('how many students?')], []);
        $call = $response->functionCalls()[0];

        $this->assertSame('ErMDCrADAWkUfRNZUqdM', $call->thoughtSignature);

        $this->client()->chat('system', [Turn::modelParts([$call])], []);

        Http::assertSent(function (Request $request): bool {
            $contents = $request->data()['contents'];

            if (($contents[0]['role'] ?? null) !== 'model') {
                return false;
            }

            $part = $contents[0]['parts'][0];

            return $part['thoughtSignature'] === 'ErMDCrADAWkUfRNZUqdM'
                && $part['functionCall']['id'] === 'call_860414';
        });
    }

    /**
     * An argument-less tool call is the common case, and PHP would otherwise
     * encode its empty argument map as a JSON list, which Gemini refuses.
     */
    public function test_it_encodes_empty_tool_arguments_as_an_object_on_the_wire(): void
    {
        Http::fake(['*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => 'ok']]]]]])]);

        $this->client()->chat('system', [
            Turn::modelParts([Part::functionCall('get_dashboard_stats', [], 'call_1')]),
        ], []);

        Http::assertSent(function (Request $request): bool {
            $body = $request->body();

            return str_contains($body, '"args":{}') && ! str_contains($body, '"args":[]');
        });
    }

    public function test_it_parses_text_and_function_call_together(): void
    {
        Http::fake([
            '*' => Http::response([
                'candidates' => [
                    ['content' => ['parts' => [
                        ['text' => 'Looking that up.'],
                        ['functionCall' => ['name' => 'search_students', 'args' => ['query' => 'Ada']]],
                    ]]],
                ],
            ]),
        ]);

        $response = $this->client()->chat('system', [Turn::userText('find Ada')], []);

        $this->assertSame('Looking that up.', $response->text());
        $this->assertTrue($response->hasFunctionCalls());
    }

    public function test_it_sends_function_response_parts_in_the_user_turn(): void
    {
        Http::fake(['*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => 'done']]]]]])]);

        $turns = [
            Turn::userText('add Ada'),
            Turn::modelParts([Part::functionCall('create_student', [], 'call_1')]),
            Turn::of(ChatRole::User, [Part::functionResponse('create_student', ['success' => true], 'call_1')]),
        ];

        $this->client()->chat('system', $turns, []);

        Http::assertSent(function (Request $request): bool {
            $contents = $request->data()['contents'];

            $this->assertCount(3, $contents);
            $this->assertSame('user', $contents[0]['role']);
            $this->assertSame('model', $contents[1]['role']);
            $this->assertSame('functionCall', array_key_first($contents[1]['parts'][0]));
            $this->assertSame('user', $contents[2]['role']);
            $this->assertSame('functionResponse', array_key_first($contents[2]['parts'][0]));
            $this->assertSame(
                ['success' => true],
                json_decode(json_encode($contents[2]['parts'][0]['functionResponse']['response']), true)['result'],
            );

            return true;
        });
    }

    public function test_it_surfaces_upstream_error_messages(): void
    {
        Http::fake([
            '*' => Http::response([
                'error' => ['message' => 'API key not valid', 'status' => 'INVALID_ARGUMENT'],
            ], 400),
        ]);

        $this->expectException(LlmException::class);
        $this->expectExceptionMessage('API key not valid');

        $this->client()->chat('system', [Turn::userText('hi')], []);
    }

    public function test_it_raises_when_the_model_returns_no_usable_content(): void
    {
        Http::fake([
            '*' => Http::response([
                'candidates' => [
                    ['finishReason' => 'SAFETY', 'content' => ['parts' => []]],
                ],
            ]),
        ]);

        $this->expectException(LlmException::class);
        $this->expectExceptionMessage('SAFETY');

        $this->client()->chat('system', [Turn::userText('hi')], []);
    }
}
