<?php

namespace Tests\Unit;

use App\Services\Ai\ValueObjects\Part;
use PHPUnit\Framework\TestCase;

class PartTest extends TestCase
{
    public function test_text_part_serialises_to_gemini_shape(): void
    {
        $this->assertSame(['text' => 'hello'], Part::text('hello')->toGeminiPart());
    }

    public function test_function_call_carries_name_args_and_id(): void
    {
        $part = Part::functionCall('create_student', ['first_name' => 'Ada'], 'call_7');

        $this->assertTrue($part->isFunctionCall());
        $this->assertSame('create_student', $part->functionCallName());
        $this->assertSame(['first_name' => 'Ada'], $part->functionCallArgs());
        $this->assertSame('call_7', $part->functionCallId());

        $this->assertSame(
            '{"functionCall":{"name":"create_student","args":{"first_name":"Ada"},"id":"call_7"}}',
            json_encode($part->toGeminiPart()),
        );
    }

    public function test_function_call_omits_id_when_absent(): void
    {
        $this->assertSame([
            'functionCall' => ['name' => 'x', 'args' => []],
        ], Part::functionCall('x', [])->toGeminiPart());

        $this->assertSame('{"functionCall":{"name":"x","args":{}}}', json_encode(Part::functionCall('x', [])->toGeminiWirePart()));
    }

    /**
     * Gemini models `functionCall.args` and `functionResponse.response` as
     * protobuf Structs, so they must serialise as JSON objects. PHP encodes an
     * empty array as `[]`, which the API rejects with INVALID_ARGUMENT
     * ("Proto field is not repeating"), so an argument-less tool call must still
     * encode as an empty object.
     */
    public function test_empty_args_encode_as_a_json_object_on_the_wire(): void
    {
        $encoded = json_encode(Part::functionCall('get_dashboard_stats', [])->toGeminiWirePart());

        $this->assertSame('{"functionCall":{"name":"get_dashboard_stats","args":{}}}', $encoded);
    }

    /**
     * The canonical shape backs the `parts` column, so it must stay an array and
     * never leak the wire-level object cast into storage.
     */
    public function test_canonical_shape_stays_arrays_for_storage(): void
    {
        $part = Part::functionCall('get_dashboard_stats', []);

        $this->assertSame(['name' => 'get_dashboard_stats', 'args' => []], $part->toGeminiPart()['functionCall']);
        $this->assertSame([], Part::fromArray($part->toArray())->functionCallArgs());
    }

    public function test_nested_argument_lists_are_left_alone(): void
    {
        $encoded = json_encode(Part::functionCall('x', ['status' => ['a', 'b']])->toGeminiWirePart());

        $this->assertSame('{"functionCall":{"name":"x","args":{"status":["a","b"]}}}', $encoded);
    }

    /**
     * Gemini 3 requires the opaque `thoughtSignature` returned alongside a
     * function call to be echoed back verbatim, and it is a base64 string
     * rather than the structured object 2.5 returned.
     */
    public function test_thought_signature_is_preserved_when_present(): void
    {
        $part = Part::functionCall('x', [], 'call_1', 'ErMDCrAD');

        $this->assertSame('ErMDCrAD', $part->thoughtSignature);
        $this->assertSame('ErMDCrAD', $part->toGeminiPart()['thoughtSignature']);
        $this->assertSame('ErMDCrAD', $part->toGeminiWirePart()['thoughtSignature']);
    }

    public function test_thought_signature_survives_a_round_trip_through_storage(): void
    {
        $restored = Part::fromArray(Part::functionCall('x', [], 'call_1', 'ErMDCrAD')->toArray());

        $this->assertSame('ErMDCrAD', $restored->thoughtSignature);
    }

    public function test_function_response_wraps_result(): void
    {
        $part = Part::functionResponse('search_students', ['total_returned' => 2], 'call_2');

        $this->assertTrue($part->isFunctionResponse());
        $this->assertSame('search_students', $part->functionResponseName());

        $this->assertSame([
            'functionResponse' => [
                'name' => 'search_students',
                'response' => ['result' => ['total_returned' => 2]],
                'id' => 'call_2',
            ],
        ], $part->toGeminiPart());

        $this->assertSame(
            '{"functionResponse":{"name":"search_students","response":{"result":{"total_returned":2}},"id":"call_2"}}',
            json_encode($part->toGeminiWirePart()),
        );
    }

    public function test_function_response_defaults_to_empty_result(): void
    {
        $part = Part::functionResponse('x', []);

        $this->assertSame([], $part->toGeminiPart()['functionResponse']['response']['result']);
    }

    /**
     * The `response` envelope is a protobuf Struct, so it must never be encoded
     * as a JSON array even when a tool returns nothing.
     */
    public function test_empty_function_response_encodes_response_as_an_object(): void
    {
        $encoded = json_encode(Part::functionResponse('x', [])->toGeminiWirePart());

        $this->assertStringContainsString('"response":{', $encoded);
        $this->assertStringNotContainsString('"response":[]', $encoded);
    }

    /**
     * A stored response must rebuild without re-wrapping its `result` payload.
     */
    public function test_function_response_round_trip_does_not_double_wrap_the_result(): void
    {
        $restored = Part::fromArray(Part::functionResponse('x', ['total' => 3])->toArray());

        $this->assertSame(['result' => ['total' => 3]], $restored->toGeminiPart()['functionResponse']['response']);
    }

    public function test_from_array_round_trips_a_text_part(): void
    {
        $original = Part::text('round trip');
        $restored = Part::fromArray($original->toArray());

        $this->assertSame('round trip', $restored->text);
        $this->assertFalse($restored->isFunctionCall());
    }

    public function test_from_array_round_trips_a_function_call(): void
    {
        $original = Part::functionCall('update_student', ['status' => 'active'], 'call_9');
        $restored = Part::fromArray($original->toArray());

        $this->assertTrue($restored->isFunctionCall());
        $this->assertSame('update_student', $restored->functionCallName());
        $this->assertSame(['status' => 'active'], $restored->functionCallArgs());
        $this->assertSame('call_9', $restored->functionCallId());
    }

    public function test_from_array_round_trips_a_function_response(): void
    {
        $original = Part::functionResponse('enroll_student', ['success' => true], 'call_3');
        $restored = Part::fromArray($original->toArray());

        $this->assertTrue($restored->isFunctionResponse());
        $this->assertSame('enroll_student', $restored->functionResponseName());
        $this->assertSame('call_3', $restored->toGeminiPart()['functionResponse']['id']);
    }

    public function test_from_array_tolerates_missing_args(): void
    {
        $restored = Part::fromArray(['functionCall' => ['name' => 'no_args']]);

        $this->assertSame('no_args', $restored->functionCallName());
        $this->assertSame([], $restored->functionCallArgs());
        $this->assertNull($restored->functionCallId());
    }

    public function test_ollama_part_uses_nested_function_key(): void
    {
        $part = Part::functionCall('list_courses', ['limit' => 5], 'call_4');

        $this->assertSame([
            'tool_calls' => [[
                'function' => [
                    'name' => 'list_courses',
                    'arguments' => ['limit' => 5],
                    'id' => 'call_4',
                ],
            ]],
        ], $part->toOllamaPart());
    }

    public function test_ollama_function_response_shape(): void
    {
        $part = Part::functionResponse('list_courses', ['total_returned' => 1]);

        $this->assertSame([
            'tool_name' => 'list_courses',
            'tool_response' => ['total_returned' => 1],
        ], $part->toOllamaPart());
    }
}
