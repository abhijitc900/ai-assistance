<?php

namespace App\Services\Ai\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Raised when a tool cannot validate or complete a request. The message is fed
 * back to the model verbatim so it can correct itself on the next turn.
 */
class ToolException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?string $toolName = null,
        int $code = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }

    public static function missingField(string $toolName, string $field): self
    {
        return new self(
            "Missing required field '{$field}' for tool '{$toolName}'.",
            $toolName,
        );
    }

    public static function invalidField(string $toolName, string $field, string $reason): self
    {
        return new self(
            "Invalid value for '{$field}' in '{$toolName}': {$reason}.",
            $toolName,
        );
    }

    public static function notFound(string $toolName, string $subject): self
    {
        return new self(
            "No {$subject} matched those details. Ask the user to confirm the identifier, or search first.",
            $toolName,
        );
    }
}
