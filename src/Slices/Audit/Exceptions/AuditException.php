<?php

namespace LaraSlice\Slices\Audit\Exceptions;

use RuntimeException;

/**
 * Domain rejection for Audit slice operations (prune), carrying a
 * C2-style category: 'conflict' (undeclared retention) or
 * 'forbidden' (unnamed prune actor).
 */
class AuditException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        public readonly string $category,
        string $message,
    ) {
        parent::__construct($message);
    }

    public static function conflict(string $code, string $message): self
    {
        return new self($code, 'conflict', $message);
    }

    public static function forbidden(string $code, string $message): self
    {
        return new self($code, 'forbidden', $message);
    }

    public static function validation(string $code, string $message): self
    {
        return new self($code, 'validation', $message);
    }
}
