<?php

namespace LaraSlice\Slices\ApiTokens\Exceptions;

use RuntimeException;

/**
 * Domain rejection carrying a registered SliceContract error code
 * (API Tokens spec §3–§4). The category follows C2 exactly
 * (validation | not-found | conflict | unauthenticated | forbidden).
 * Mirrors PartyException.
 */
class ApiTokenException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        public readonly string $category,
        string $message,
    ) {
        parent::__construct($message);
    }

    public static function validation(string $code, string $message): self
    {
        return new self($code, 'validation', $message);
    }

    public static function notFound(string $code, string $message): self
    {
        return new self($code, 'not-found', $message);
    }

    public static function conflict(string $code, string $message): self
    {
        return new self($code, 'conflict', $message);
    }

    public static function forbidden(string $code, string $message): self
    {
        return new self($code, 'forbidden', $message);
    }

    /** HTTP status for the C2 category (for HTTP renderers). */
    public function httpStatus(): int
    {
        return match ($this->category) {
            'validation' => 422,
            'not-found' => 404,
            'conflict' => 409,
            'forbidden' => 403,
            'unauthenticated' => 401,
            default => 500,
        };
    }
}
