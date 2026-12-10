<?php

namespace LaraSlice\Slices\Users\Exceptions;

use RuntimeException;

/**
 * Lifecycle rejection carrying a SliceContract error code (Users
 * spec.md §5 / vectors U-V*). The category follows C2 exactly
 * (validation | not-found | conflict | unauthenticated | forbidden |
 * internal). Mirrors PartyException.
 */
class UserLifecycleException extends RuntimeException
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

    public static function conflict(string $code, string $message): self
    {
        return new self($code, 'conflict', $message);
    }

    public static function forbidden(string $code, string $message): self
    {
        return new self($code, 'forbidden', $message);
    }

    public static function unauthenticated(string $code, string $message): self
    {
        return new self($code, 'unauthenticated', $message);
    }
}
