<?php

declare(strict_types=1);

namespace LaraSlice\Commands\Concerns;

use Illuminate\Console\OutputStyle;
use Illuminate\Console\View\Components\Factory as ComponentsFactory;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Track B (Phase 0) — structured CLI output discipline.
 *
 * Commands using this trait accept `--format=json`. In JSON mode:
 *  - the ONLY stdout payload is one JSON object (unicode
 *    unescaped), so agents can parse it without scraping prose;
 *  - failures are coded: {success:false, error:{code, message}}
 *    with a stable machine-readable code, never a bare prompt
 *    or an unstructured error line.
 *
 * Round 2 (WS4): two tiers, honestly distinguished.
 *  - Native payload: the command builds its own structured
 *    object and emitJson()s it (core 12 + Tier-A non-core).
 *  - Envelope: a command that sets `protected bool
 *    $jsonEnvelope = true;` gets execute() wrapped — its normal
 *    output is captured and re-emitted as one JSON object
 *    {success, command, exit_code, output: [lines]}. The lines
 *    are the command's own words, ANSI-stripped; no structure
 *    is invented beyond the envelope. Exceptions become coded
 *    errors instead of stack traces on stdout.
 */
trait JsonOutput
{
    protected function wantsJson(): bool
    {
        // Core CLI (WS3): `--json` is the canonical flag on the
        // twelve core commands; `--format=json` remains accepted
        // everywhere it already existed.
        return ($this->hasOption('json') && $this->option('json'))
            || ($this->hasOption('format') && $this->option('format') === 'json');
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

    /**
     * Envelope tier (opt-in via `protected bool $jsonEnvelope
     * = true;` in the using command). Native-payload commands
     * do not set the property and pass straight through, so
     * core/Tier-A behaviour is byte-identical to before.
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (empty($this->jsonEnvelope) || ! $this->wantsJson()) {
            return parent::execute($input, $output);
        }

        $buffer = new BufferedOutput;
        $realOutput = $this->output;
        $realComponents = $this->components ?? null;
        $this->output = new OutputStyle($input, $buffer);
        $this->components = new ComponentsFactory($this->output);

        try {
            $exit = parent::execute($input, $this->output);
            $error = null;
        } catch (\Throwable $e) {
            $exit = 1;
            $error = ['code' => 'E_COMMAND_FAILED', 'message' => $e->getMessage()];
        } finally {
            $captured = $buffer->fetch();
            $this->output = $realOutput;
            if ($realComponents !== null) {
                $this->components = $realComponents;
            }
        }

        $lines = [];
        foreach (preg_split('/\R/', (string) $captured) ?: [] as $line) {
            $line = rtrim((string) preg_replace('/\e\[[0-9;]*m/', '', $line));
            if ($line !== '') {
                $lines[] = $line;
            }
        }

        $payload = [
            'success' => $exit === 0,
            'command' => $this->getName(),
            'exit_code' => $exit,
            'output' => $lines,
        ];
        if ($error !== null) {
            $payload['error'] = $error;
        }

        return $this->emitJson($payload, $exit);
    }
}
