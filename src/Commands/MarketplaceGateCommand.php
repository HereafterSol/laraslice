<?php

declare(strict_types=1);

namespace LaraSlice\Commands;

use Illuminate\Console\Command;
use LaraSlice\Commands\Concerns\JsonOutput;
use LaraSlice\Core\Governance\MarketplaceGate;

/**
 * Evaluate a local bundle directory against D18 pre-opening gates (Marketplace remains CLOSED).
 */
final class MarketplaceGateCommand extends Command
{
    use JsonOutput;

    protected $signature = 'slice:marketplace-gate
                            {bundle : Path to candidate slice bundle directory}
                            {--key-id= : Trusted key ID}
                            {--secret= : Trusted key HMAC secret}
                            {--format=text : Output format: text or json} {--json : Emit one JSON object instead of text}';

    protected $description = 'Evaluate a candidate slice bundle against D18 closed-marketplace pre-opening security gates.';

    public function handle(): int
    {
        $this->beginJson();
        $bundleDir = (string) $this->argument('bundle');
        if (! is_dir($bundleDir)) {
            return $this->codedError('E_BUNDLE_NOT_FOUND', "Bundle directory not found: {$bundleDir}", Command::FAILURE);
        }

        $keyId = (string) ($this->option('key-id') ?? '');
        $secret = (string) ($this->option('secret') ?? '');
        $trustedKeys = ($keyId !== '' && $secret !== '') ? [$keyId => $secret] : [];

        $result = MarketplaceGate::evaluate($bundleDir, ['trusted_keys' => $trustedKeys]);
        if ($this->wantsJson()) {
            return $this->emitJson(['success' => (bool) ($result['allowed'] ?? false)] + $result, ($result['allowed'] ?? false) ? Command::SUCCESS : Command::FAILURE);
        }

        $this->line('Marketplace status: '.$result['marketplace_status'].' (D18: remote marketplace remains CLOSED)');
        $this->line('Allowed: '.(($result['allowed'] ?? false) ? 'YES' : 'NO'));
        foreach ($result['issues'] ?? [] as $issue) {
            $this->warn("[{$issue['gate']}] {$issue['code']}: {$issue['message']}");
        }

        return ($result['allowed'] ?? false) ? Command::SUCCESS : Command::FAILURE;
    }
}
