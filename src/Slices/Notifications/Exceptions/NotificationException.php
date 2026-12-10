<?php

namespace LaraSlice\Slices\Notifications\Exceptions;

use RuntimeException;

/**
 * Domain rejection carrying a registered SliceContract error
 * code (Notifications spec §3–§4). Mirrors WebhookException.
 */
class NotificationException extends RuntimeException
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
