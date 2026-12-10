<?php

declare(strict_types=1);

namespace LaraSlice\Core\Governance;

use RuntimeException;

final class PolicyViolationException extends RuntimeException
{
    public function __construct(
        public readonly string $control,
        string $message,
        public readonly string $errorCode = 'E_POLICY_IMMUTABLE',
    ) {
        parent::__construct($message);
    }
}
