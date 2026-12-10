<?php

declare(strict_types=1);

namespace LaraSlice\Commands\Concerns;

/**
 * Track B (Phase 0) — structured CLI output discipline.
 *
 * Commands using this trait accept `--format=json`. In JSON mode:
 *  - the ONLY stdout payload is one JSON object (unicode
 *    unescaped), so agents can parse it without scraping prose;
 *  - failures are coded: {success:false, error:{code, message}}
 *    with a stable machine-readable code, never a bare prompt
 *    or an unstructured error line.
 */
trait JsonOutput
{
    protected function wantsJson(): bool
    {
        return $this->hasOption('format') && $this->option('format') === 'json';
    }

    /**
     * Call at the top of handle() in JSON mode: silences all
     * normal-verbosity chatter (lines, tables, component
     * messages) so the JSON payload is the only stdout content.
     */
    protected function beginJson(): void
    {
        if ($this->wantsJson()) {
            $this->output->setVerbosity(\Symfony\Component\Console\Output\OutputInterface::VERBOSITY_QUIET);
        }
    }

    /** @param array<string, mixed> $payload */
    protected function emitJson(array $payload, int $exit = 0): int
    {
        $this->output->writeln(
            (string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            \Symfony\Component\Console\Output\OutputInterface::VERBOSITY_QUIET
        );

        return $exit;
    }

    protected function codedError(string $code, string $message, int $exit = 1): int
    {
        if ($this->wantsJson()) {
            return $this->emitJson(['success' => false, 'error' => ['code' => $code, 'message' => $message]], $exit);
        }
        $this->error($message);

        return $exit;
    }
}
