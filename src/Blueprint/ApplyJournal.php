<?php

declare(strict_types=1);

namespace LaraSlice\Blueprint;

use Illuminate\Support\Str;

/**
 * Journal of blueprint applies (WS3): every apply — CLI
 * `slice:blueprint:apply` or MCP `declaration_apply` — records
 * what it created, under which plan_hash, proposed by whom, and
 * whether migrations ran. The journal is what makes
 * `slice:rollback` / MCP `declaration_undo` possible and
 * honest: undo only ever removes a slice directory this journal
 * says an apply created, and refuses when migrations ran (the
 * database side then needs a deliberate migrate:rollback, not
 * a silent file delete).
 *
 * Storage: one JSON file, append-under-lock, path configurable
 * via `laraslice.ai.apply_journal_path` (default
 * storage/app/laraslice/apply-journal.json).
 */
final class ApplyJournal
{
    public function __construct(private readonly ?string $path = null) {}

    public function path(): string
    {
        if ($this->path !== null && $this->path !== '') {
            return $this->path;
        }
        $configured = function_exists('config') ? config('laraslice.ai.apply_journal_path') : null;
        if (is_string($configured) && $configured !== '') {
            return $configured;
        }

        return function_exists('storage_path')
            ? storage_path('app/laraslice/apply-journal.json')
            : sys_get_temp_dir().'/laraslice-apply-journal.json';
    }

    /**
     * @param  array{source: string, handle: string, name: string, target: string, plan_hash: string, proposal_id?: ?string, proposer?: ?string, migrated?: bool}  $entry
     * @return array<string, mixed> the recorded entry (with id)
     */
    public function record(array $entry): array
    {
        $recorded = [
            'id' => (string) Str::uuid(),
            'at' => gmdate('Y-m-d\TH:i:s\Z'),
            'source' => $entry['source'],
            'handle' => $entry['handle'],
            'name' => $entry['name'],
            'target' => $entry['target'],
            'plan_hash' => $entry['plan_hash'],
            'proposal_id' => $entry['proposal_id'] ?? null,
            'proposer' => $entry['proposer'] ?? null,
            'migrated' => (bool) ($entry['migrated'] ?? false),
            'undone_at' => null,
        ];
        $this->mutate(static function (array $entries) use ($recorded): array {
            $entries[] = $recorded;

            return $entries;
        });

        return $recorded;
    }

    /** @return list<array<string, mixed>> oldest first */
    public function entries(): array
    {
        $path = $this->path();
        if (! is_file($path)) {
            return [];
        }
        $decoded = json_decode((string) file_get_contents($path), true);

        return is_array($decoded) && array_is_list($decoded) ? $decoded : [];
    }

    /** The most recent apply that has not been undone, if any. */
    public function lastActive(): ?array
    {
        foreach (array_reverse($this->entries()) as $entry) {
            if (empty($entry['undone_at'])) {
                return $entry;
            }
        }

        return null;
    }

    public function markUndone(string $id): void
    {
        $this->mutate(static function (array $entries) use ($id): array {
            foreach ($entries as $i => $entry) {
                if (($entry['id'] ?? null) === $id) {
                    $entries[$i]['undone_at'] = gmdate('Y-m-d\TH:i:s\Z');
                }
            }

            return $entries;
        });
    }

    /** @param callable(list<array<string, mixed>>): list<array<string, mixed>> $fn */
    private function mutate(callable $fn): void
    {
        $path = $this->path();
        $dir = dirname($path);
        if (! is_dir($dir) && ! mkdir($dir, 0755, true) && ! is_dir($dir)) {
            throw new \RuntimeException("Unable to create apply-journal directory [{$dir}].");
        }
        $handle = fopen($path, 'c+');
        if ($handle === false) {
            throw new \RuntimeException("Unable to open apply journal [{$path}].");
        }
        try {
            flock($handle, LOCK_EX);
            $raw = stream_get_contents($handle);
            $entries = is_string($raw) && $raw !== '' ? json_decode($raw, true) : [];
            $entries = is_array($entries) && array_is_list($entries) ? $entries : [];
            $entries = $fn($entries);
            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, (string) json_encode($entries, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            fflush($handle);
            flock($handle, LOCK_UN);
        } finally {
            fclose($handle);
        }
    }
}
