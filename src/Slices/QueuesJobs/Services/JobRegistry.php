<?php

namespace LaraSlice\Slices\QueuesJobs\Services;

use LaraSlice\Slices\QueuesJobs\Exceptions\QueuesJobsException;

/**
 * The job registry (QJ-R1): policy AS DATA, read from
 * config('laraslice.queues.registry') — a list of entries
 * {name, job, queue, attempts, timeout, backoff}. Governance
 * reads policy ONLY from here (QJ-I5); callers cannot pass
 * ad-hoc overrides.
 *
 * An entry is looked up by job class OR by logical name. A job
 * with no entry resolves to the declared default policy
 * (config laraslice.queues.default_policy) flagged
 * registered: false (QJ-R2) — unregistered jobs are governed
 * and visible, never hidden (QJ-I2).
 */
class JobRegistry
{
    /** @return array<int, array<string, mixed>> raw registry entries */
    public function entries(): array
    {
        $entries = config('laraslice.queues.registry', []);

        return is_array($entries) ? array_values($entries) : [];
    }

    /** The raw entry for a job class or logical name, if any. */
    public function find(string $key): ?array
    {
        foreach ($this->entries() as $entry) {
            if (! is_array($entry)) {
                continue;
            }
            if (($entry['job'] ?? null) === $key || ($entry['name'] ?? null) === $key) {
                return $entry;
            }
        }

        return null;
    }

    public function isRegistered(string $key): bool
    {
        return $this->find($key) !== null;
    }

    /** An entry is valid only under QJ-R1's shape rules. */
    public static function isValidEntry(array $entry): bool
    {
        if (! isset($entry['queue']) || ! is_string($entry['queue']) || $entry['queue'] === '') {
            return false;
        }
        if (! isset($entry['attempts']) || ! is_int($entry['attempts']) || $entry['attempts'] < 1) {
            return false;
        }
        if (! isset($entry['timeout']) || ! is_int($entry['timeout']) || $entry['timeout'] < 1) {
            return false;
        }
        if (! isset($entry['backoff']) || ! is_array($entry['backoff'])) {
            return false;
        }
        foreach ($entry['backoff'] as $step) {
            if (! is_int($step) || $step < 0) {
                return false;
            }
        }

        return true;
    }

    /**
     * Resolve the effective policy for a job class or logical
     * name.
     *
     * @return array{job: string, name: ?string, registered: bool, queue: string, attempts: int, timeout: int, backoff: int[]}
     *
     * @throws QueuesJobsException queuesjobs.invalid_policy when the
     *                             registry entry exists but is invalid (QJ-R1).
     */
    public function policyFor(string $key): array
    {
        $entry = $this->find($key);
        if ($entry === null) {
            $default = (array) config('laraslice.queues.default_policy', []);

            return [
                'job' => $key,
                'name' => null,
                'registered' => false,
                'queue' => (string) ($default['queue'] ?? 'default'),
                'attempts' => (int) ($default['attempts'] ?? 3),
                'timeout' => (int) ($default['timeout'] ?? 60),
                'backoff' => array_values(array_map('intval', (array) ($default['backoff'] ?? [10, 60, 300]))),
            ];
        }
        if (! self::isValidEntry($entry)) {
            throw QueuesJobsException::validation(
                'queuesjobs.invalid_policy',
                "That job's registry policy is not valid."
            );
        }

        return [
            'job' => (string) ($entry['job'] ?? $key),
            'name' => isset($entry['name']) ? (string) $entry['name'] : null,
            'registered' => true,
            'queue' => (string) $entry['queue'],
            'attempts' => (int) $entry['attempts'],
            'timeout' => (int) $entry['timeout'],
            'backoff' => array_values(array_map('intval', $entry['backoff'])),
        ];
    }
}
