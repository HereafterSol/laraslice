<?php

declare(strict_types=1);

namespace LaraSlice\Commands;

use Illuminate\Console\Command;
use LaraSlice\Commands\Concerns\JsonOutput;
use LaraSlice\Core\Governance\RestoreDrillService;

/**
 * CLI wrapper for Studio state export & clean-environment restore verification (Item 10).
 */
final class StudioRestoreDrillCommand extends Command
{
    use JsonOutput;

    protected $signature = 'slice:restore-drill
                            {--export= : Write Studio state bundle JSON to this file}
                            {--restore= : Restore and verify Studio state from this bundle file}
                            {--key-id= : Signing key ID when exporting or verifying}
                            {--secret= : HMAC signing secret for signing/verification}
                            {--allow-key-loss : Allow documented key-loss recovery path when digest is intact}
                            {--format=text : Output format: text or json} {--json : Emit one JSON object instead of text}';

    protected $description = 'Export or restore-verify Studio governance state and tamper-evident audit hash chain (with key-loss check).';

    public function handle(): int
    {
        $this->beginJson();

        $exportPath = $this->option('export') ? (string) $this->option('export') : null;
        $restorePath = $this->option('restore') ? (string) $this->option('restore') : null;
        $keyId = (string) ($this->option('key-id') ?? '');
        $secret = (string) ($this->option('secret') ?? '');

        if ($exportPath !== null) {
            $bundle = RestoreDrillService::exportState([
                'key_id' => $keyId,
                'signing_secret' => $secret,
            ]);
            $dir = dirname($exportPath);
            if (! is_dir($dir)) {
                mkdir($dir, 0775, true);
            }
            file_put_contents($exportPath, (string) json_encode($bundle, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            if ($this->wantsJson()) {
                return $this->emitJson(['success' => true, 'exported_to' => $exportPath, 'subject' => $bundle['subject']]);
            }
            $this->info("Exported Studio state bundle to {$exportPath} (digest: {$bundle['subject']['digest_sha256']})");

            return self::SUCCESS;
        }

        if ($restorePath !== null) {
            if (! is_file($restorePath)) {
                return $this->codedError('E_BUNDLE_NOT_FOUND', "Bundle file not found: {$restorePath}", Command::FAILURE);
            }
            $bundle = json_decode((string) file_get_contents($restorePath), true);
            if (! is_array($bundle)) {
                return $this->codedError('E_BUNDLE_INVALID', 'Malformed JSON bundle.', Command::FAILURE);
            }
            $trustedKeys = ($keyId !== '' && $secret !== '') ? [$keyId => $secret] : [];
            $res = RestoreDrillService::restoreAndVerify($bundle, [
                'trusted_keys' => $trustedKeys,
                'allow_key_loss_recovery' => (bool) $this->option('allow-key-loss'),
            ]);
            if ($this->wantsJson()) {
                return $this->emitJson(['success' => (bool) ($res['restored'] ?? false)] + $res, ($res['restored'] ?? false) ? Command::SUCCESS : Command::FAILURE);
            }
            $status = ($res['restored'] ?? false) ? 'VERIFIED' : 'FAILED';
            $this->line("Restore drill {$status} (audit_chain_ok=".(($res['audit_chain_ok'] ?? false) ? 'true' : 'false').", signature={$res['signature_status']})");

            return ($res['restored'] ?? false) ? Command::SUCCESS : Command::FAILURE;
        }

        return $this->codedError('E_INPUT_REQUIRED', 'Specify --export=<file> or --restore=<file>.', Command::FAILURE);
    }
}
