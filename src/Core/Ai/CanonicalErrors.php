<?php

declare(strict_types=1);

namespace LaraSlice\Core\Ai;

/**
 * Canonical Error Registry for C11 / P-AI-CONSUMER (v0.1 DRAFT).
 *
 * Maps stable machine-readable error codes to HTTP statuses, categories,
 * retryability flags, and human-readable remediation descriptions across CLI,
 * MCP, HTTP Metadata/Explorer, and Copilot surfaces.
 */
final class CanonicalErrors
{
    /** @var array<string, array{code: string, http_status: int, retryable: bool, category: string, description: string}> */
    public const REGISTRY = [
        'E_SLICE_NOT_FOUND' => [
            'code' => 'E_SLICE_NOT_FOUND',
            'http_status' => 404,
            'retryable' => false,
            'category' => 'not_found',
            'description' => 'Slice handle or path does not match any discovered slice.',
        ],
        'E_AMBIGUOUS_SLICE' => [
            'code' => 'E_AMBIGUOUS_SLICE',
            'http_status' => 422,
            'retryable' => false,
            'category' => 'conflict',
            'description' => 'Multiple slices share this name; supply exact path.',
        ],
        'E_CORE_SLICE_LOCKED' => [
            'code' => 'E_CORE_SLICE_LOCKED',
            'http_status' => 403,
            'retryable' => false,
            'category' => 'auth',
            'description' => 'Core package slice is read-only in Studio and agent write paths.',
        ],
        'E_CONFIRMATION_REQUIRED' => [
            'code' => 'E_CONFIRMATION_REQUIRED',
            'http_status' => 409,
            'retryable' => false,
            'category' => 'state',
            'description' => 'Write operation requires a confirmed proposal token.',
        ],
        'E_CONFIRMATION_EXPIRED' => [
            'code' => 'E_CONFIRMATION_EXPIRED',
            'http_status' => 410,
            'retryable' => true,
            'category' => 'state',
            'description' => 'Confirmation TTL elapsed; generate a fresh proposal.',
        ],
        'E_CONFIRMATION_MISMATCH' => [
            'code' => 'E_CONFIRMATION_MISMATCH',
            'http_status' => 409,
            'retryable' => false,
            'category' => 'conflict',
            'description' => 'Supplied arguments or plan hash do not match the confirmed proposal.',
        ],
        'E_VALIDATION_FAILED' => [
            'code' => 'E_VALIDATION_FAILED',
            'http_status' => 422,
            'retryable' => false,
            'category' => 'validation',
            'description' => 'Request or declaration failed validation rules.',
        ],
        'E_PERMISSION_DENIED' => [
            'code' => 'E_PERMISSION_DENIED',
            'http_status' => 403,
            'retryable' => false,
            'category' => 'auth',
            'description' => 'Caller lacks required role or permission scope.',
        ],
        'E_TENANT_REQUIRED' => [
            'code' => 'E_TENANT_REQUIRED',
            'http_status' => 403,
            'retryable' => false,
            'category' => 'auth',
            'description' => 'Multi-tenant context is unbound (fail-closed).',
        ],
        'E_POLICY_IMMUTABLE' => [
            'code' => 'E_POLICY_IMMUTABLE',
            'http_status' => 403,
            'retryable' => false,
            'category' => 'auth',
            'description' => 'Protected policy-as-code constraint cannot be weakened at runtime.',
        ],
        'E_STALE_MANIFEST' => [
            'code' => 'E_STALE_MANIFEST',
            'http_status' => 409,
            'retryable' => true,
            'category' => 'conflict',
            'description' => 'Manifest digest changed since read; reload before re-applying.',
        ],
        'E_BUDGET_EXCEEDED' => [
            'code' => 'E_BUDGET_EXCEEDED',
            'http_status' => 413,
            'retryable' => false,
            'category' => 'budget',
            'description' => 'Payload exceeds context rung UTF-8 byte budget; paginate or narrow scope.',
        ],
        'E_PROVIDER_UNAVAILABLE' => [
            'code' => 'E_PROVIDER_UNAVAILABLE',
            'http_status' => 503,
            'retryable' => true,
            'category' => 'provider',
            'description' => 'Configured CLI seat or HTTP AI provider is unavailable.',
        ],
        'E_RATE_LIMITED' => [
            'code' => 'E_RATE_LIMITED',
            'http_status' => 429,
            'retryable' => true,
            'category' => 'provider',
            'description' => 'Rate limit exceeded; retry after backoff.',
        ],
    ];

    /** @return list<array{code: string, http_status: int, retryable: bool, category: string, description: string}> */
    public static function all(): array
    {
        return array_values(self::REGISTRY);
    }

    /** @return list<string> */
    public static function codes(): array
    {
        return array_keys(self::REGISTRY);
    }

    public static function isRegistered(string $code): bool
    {
        return isset(self::REGISTRY[$code]);
    }

    /**
     * Build a canonical error payload compliant with C11.
     *
     * @param  array<string, mixed>  $details
     * @return array<string, mixed>
     */
    public static function payload(string $code, ?string $message = null, array $details = []): array
    {
        $entry = self::REGISTRY[$code] ?? [
            'code' => $code,
            'http_status' => 400,
            'retryable' => false,
            'category' => 'validation',
            'description' => $message ?? $code,
        ];

        $out = [
            'success' => false,
            'error' => [
                'code' => $entry['code'],
                'http_status' => $entry['http_status'],
                'category' => $entry['category'],
                'retryable' => $entry['retryable'],
                'message' => $message ?: $entry['description'],
            ],
        ];
        if ($details !== []) {
            $out['error']['details'] = $details;
        }

        return $out;
    }
}
