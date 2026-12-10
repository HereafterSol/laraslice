<?php

namespace LaraSlice\Tests\Unit\Slices;

use PHPUnit\Framework\TestCase;

/**
 * G1 drift check (Party-slice panel, 9 Dec 2026): the shipped Users
 * slice must not drift from its recorded declaration parity.
 *
 * Four views of the same inventory are compared, in both directions:
 *  - the tables its migrations create,
 *  - the models in Models/ (each model's $table),
 *  - the manifest child_tables (slice.json + slice.yaml) plus the
 *    root table,
 *  - parity.json — the classification of every table as users-owned,
 *    auth-owned (stored here) or application-extension.
 *
 * Any new table, model or manifest entry that is not classified in
 * parity.json fails here, as does a classified table that disappears.
 */
class UsersDeclarationParityTest extends TestCase
{
    private string $sliceDir;

    protected function setUp(): void
    {
        $this->sliceDir = realpath(__DIR__.'/../../../src/Slices/Users');
    }

    private function migrationTables(): array
    {
        $tables = [];
        foreach (glob($this->sliceDir.'/Migrations/*.php') as $file) {
            $src = file_get_contents($file);
            if (preg_match_all("/Schema::create\\('([a-z0-9_]+)'/", $src, $m)) {
                foreach ($m[1] as $t) {
                    $tables[$t] = true;
                }
            }
        }

        return array_keys($tables);
    }

    private function modelTables(): array
    {
        $map = [];
        foreach (glob($this->sliceDir.'/Models/*.php') as $file) {
            $src = file_get_contents($file);
            if (preg_match("/protected \\\$table = '([a-z0-9_]+)'/", $src, $m)) {
                $map[$m[1]] = basename($file, '.php');
            }
        }

        return $map;
    }

    private function parity(): array
    {
        return json_decode(file_get_contents($this->sliceDir.'/parity.json'), true);
    }

    public function test_migrations_models_and_parity_inventory_agree(): void
    {
        $parity = $this->parity();
        $parityTables = array_column($parity['tables'], 'table');
        sort($parityTables);

        $migrations = $this->migrationTables();
        sort($migrations);
        $this->assertSame($migrations, $parityTables,
            'Migrations create tables that parity.json does not classify (or vice versa). Classify the table in parity.json (G1).');

        $models = $this->modelTables();
        $parityModels = [];
        foreach ($parity['tables'] as $row) {
            $parityModels[$row['table']] = $row['model'];
        }
        ksort($models);
        ksort($parityModels);
        $this->assertSame($models, $parityModels,
            'Models/ and parity.json disagree on the model <-> table inventory.');
    }

    public function test_manifest_child_tables_match_migrations(): void
    {
        $migrations = $this->migrationTables();

        $json = json_decode(file_get_contents($this->sliceDir.'/slice.json'), true);
        $fromJson = array_merge(['users'], $json['child_tables'] ?? []);
        sort($fromJson);
        $sorted = $migrations;
        sort($sorted);
        $this->assertSame($sorted, $fromJson,
            'slice.json child_tables (+ root "users") drifted from the migration tables.');

        $yaml = file_get_contents($this->sliceDir.'/slice.yaml');
        $this->assertMatchesRegularExpression('/^child_tables:\n((?:  - .*\n)+)/m', $yaml, 'slice.yaml child_tables block not found');
        preg_match('/^child_tables:\n((?:  - .*\n)+)/m', $yaml, $m);
        $fromYaml = array_map(fn ($l) => trim(substr(trim($l), 2)), explode("\n", trim($m[1])));
        $fromYaml = array_merge(['users'], $fromYaml);
        sort($fromYaml);
        $this->assertSame($sorted, $fromYaml,
            'slice.yaml child_tables (+ root "users") drifted from the migration tables.');
    }

    public function test_every_table_has_a_valid_owner_classification(): void
    {
        foreach ($this->parity()['tables'] as $row) {
            $this->assertContains($row['owner'], ['users', 'auth', 'application'],
                "Table {$row['table']} has an unrecognised owner classification.");
            if ($row['owner'] === 'users') {
                $this->assertContains($row['table'], ['users', 'user_details'],
                    'Only the declaration\'s two models (principal, user_profile) may be users-owned.');
            }
        }
    }
}
