<?php

declare(strict_types=1);

namespace LaraSlice\Core\Ai;

/**
 * Normative AI Context Budgets (Track B).
 *
 * All normative limits are specified and checked strictly in UTF-8 BYTES
 * (`strlen()`). Approximate token figures are included strictly as informative
 * guidance (~4 UTF-8 bytes per token).
 */
final class ContextBudgets
{
    public const SPEC = 'laraslice/context-budgets/v1';

    public const NORMATIVE_UNIT = 'utf8_bytes';

    /** Rung caps measured strictly in UTF-8 bytes. */
    public const RUNG_8K_CONTEXT_MAX_BYTES = 32768;

    public const RUNG_8K_INDEX_PAGE_MAX_BYTES = 16384;

    public const RUNG_8K_DESCRIBE_MAX_BYTES = 8192;

    public const RUNG_8K_CODE_MAP_MAX_BYTES = 4096;

    public const SKILL_CORE_MAX_BYTES = 32768;

    public const SKILL_OPERATIONS_LITE_MAX_BYTES = 16384;

    /** @return array<string, mixed> */
    public static function descriptor(): array
    {
        return [
            'spec' => self::SPEC,
            'normative_unit' => self::NORMATIVE_UNIT,
            'note' => 'All normative enforcement uses exact UTF-8 byte lengths (strlen). Approximate token counts are informative only.',
            'rungs' => [
                '8k' => [
                    'context_window_max_bytes' => self::RUNG_8K_CONTEXT_MAX_BYTES,
                    'index_page_max_bytes' => self::RUNG_8K_INDEX_PAGE_MAX_BYTES,
                    'describe_max_bytes' => self::RUNG_8K_DESCRIBE_MAX_BYTES,
                    'code_map_max_bytes' => self::RUNG_8K_CODE_MAP_MAX_BYTES,
                    'informative_tokens' => 8192,
                ],
                '32k' => [
                    'context_window_max_bytes' => 131072,
                    'index_page_max_bytes' => 65536,
                    'describe_max_bytes' => 24576,
                    'code_map_max_bytes' => 16384,
                    'informative_tokens' => 32768,
                ],
                '128k' => [
                    'context_window_max_bytes' => 524288,
                    'index_page_max_bytes' => 131072,
                    'describe_max_bytes' => 65536,
                    'code_map_max_bytes' => 32768,
                    'informative_tokens' => 131072,
                ],
            ],
            'skills' => [
                'core_max_bytes' => self::SKILL_CORE_MAX_BYTES,
                'core_informative_tokens' => 8192,
                'operations_lite_max_bytes' => self::SKILL_OPERATIONS_LITE_MAX_BYTES,
                'operations_lite_informative_tokens' => 4096,
            ],
        ];
    }

    public static function measureUtf8Bytes(mixed $payload): int
    {
        if (is_string($payload)) {
            return strlen($payload);
        }

        return strlen((string) json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    /** Compute default safe per_page count so an 8k index response fits inside the UTF-8 byte budget. */
    public static function recommendedPageSizeFor8k(array $items): int
    {
        if ($items === []) {
            return 25;
        }
        $sample = array_slice($items, 0, min(20, count($items)));
        $perItem = max(1, (int) ceil(self::measureUtf8Bytes($sample) / count($sample)));
        $envelopeOverhead = 512;
        $fit = (int) floor((self::RUNG_8K_INDEX_PAGE_MAX_BYTES - $envelopeOverhead) / max(1, $perItem));

        return max(1, min(100, $fit));
    }
}
