<?php

declare(strict_types=1);

namespace LaraSlice\Tests\Feature\Generator;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Carbon;
use LaraSlice\Generator\Provenance;
use LaraSlice\Generator\SliceGenerator;
use LaraSlice\Generator\SliceModifier;
use LaraSlice\Tests\TestCase;

/**
 * Phase 1 items 2/8: provenance manifest, hand-edit boundary,
 * and the regeneration gate (same declaration → byte-identical
 * trees).
 */
final class ProvenanceTest extends TestCase
{
    private string $slicesPath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->slicesPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'laraslice-prov-'.bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->slicesPath);
        parent::tearDown();
    }

    private function fields(): array
    {
        return [
            ['name' => 'title', 'label' => 'Title', 'type' => 'string', 'required' => true],
            ['name' => 'body', 'label' => 'Body', 'type' => 'text', 'required' => false],
        ];
    }

    public function test_generated_slice_carries_provenance_and_verifies_ok(): void
    {
        $path = (new SliceGenerator($this->slicesPath, 'App\\Slices'))->generate('Fieldnote', $this->fields());
        $this->assertFileExists($path.'/provenance.json');
        $manifest = Provenance::read($path);
        $this->assertSame('laraslice/slice-generator', $manifest['generator']);
        $this->assertNotEmpty($manifest['declaration_hash']);
        $this->assertArrayHasKey('Models/Fieldnote.php', $manifest['files']);
        $result = Provenance::verify($path);
        $this->assertSame('ok', $result['status'], json_encode($result));
    }

    public function test_hand_edit_and_deletion_are_detected_additions_are_allowed(): void
    {
        $path = (new SliceGenerator($this->slicesPath, 'App\\Slices'))->generate('Fieldnote', $this->fields());
        file_put_contents($path.'/Models/Fieldnote.php', file_get_contents($path.'/Models/Fieldnote.php')."\n// hand edit\n");
        $result = Provenance::verify($path);
        $this->assertSame('hand-edited', $result['status']);
        $this->assertContains('Models/Fieldnote.php', $result['modified']);

        file_put_contents($path.'/Services/Extra.php', "<?php // hand-written\n");
        $result = Provenance::verify($path);
        $this->assertContains('Services/Extra.php', $result['added']);

        unlink($path.'/Models/Fieldnote.php');
        $result = Provenance::verify($path);
        $this->assertContains('Models/Fieldnote.php', $result['missing']);
    }

    /**
     * B2 remainder: sanctioned SliceModifier writes refresh provenance
     * directly (end-of-operation hook), so tool-driven changes —
     * including files written after the manifest, like child-table
     * routes — are never misreported as hand edits.
     */
    public function test_sanctioned_modifier_writes_refresh_provenance(): void
    {
        $path = (new SliceGenerator($this->slicesPath, 'App\\Slices'))->generate('Fieldnote', $this->fields());
        $modifier = (new SliceModifier($this->slicesPath, 'App\\Slices'))->forSliceDir($path);

        $modifier->addField('Fieldnote', 'summary', 'text', true);
        $result = Provenance::verify($path);
        $this->assertSame('ok', $result['status'], 'addField: '.json_encode($result));

        $modifier->addChildTable('Fieldnote', 'Attachments', 'hasMany', [
            ['name' => 'file_name', 'type' => 'string', 'required' => true],
        ]);
        $result = Provenance::verify($path);
        $this->assertSame('ok', $result['status'], 'addChildTable: '.json_encode($result));
        $this->assertSame([], $result['modified']);
        $this->assertSame([], $result['added']);
    }

    public function test_regeneration_gate_same_declaration_byte_identical_trees(): void
    {
        // Deterministic clock (Round 13 WS-B): the migration
        // filename carries a Y_m_d_His timestamp, so two
        // regenerations straddling a wall-clock second boundary
        // produced different trees with identical file contents
        // (the Round 12 full-suite timing flake). The generator
        // reads the Carbon clock, so freeze it -- no sleeping,
        // no assertion weakened; the frozen filename itself is
        // asserted exactly below.
        Carbon::setTestNow('2026-12-14 07:21:21');
        try {
            $a = (new SliceGenerator($this->slicesPath.'/a', 'App\\Slices'))->generate('Fieldnote', $this->fields());
            $b = (new SliceGenerator($this->slicesPath.'/b', 'App\\Slices'))->generate('Fieldnote', $this->fields());
        } finally {
            Carbon::setTestNow();
        }
        $this->assertSame(Provenance::hashTree($a), Provenance::hashTree($b), 'Regenerating the same declaration must produce a byte-identical tree.');
        $pa = Provenance::read($a);
        $pb = Provenance::read($b);
        $this->assertSame($pa['files'], $pb['files']);
        $this->assertSame($pa['declaration_hash'], $pb['declaration_hash']);
        $this->assertArrayHasKey(
            'Migrations/2026_12_14_072121_create_fieldnotes_table.php',
            $pa['files'],
            'Migration filename must come from the (freezable) Carbon clock.'
        );
        $this->assertSame($pa['generated_at'], $pb['generated_at']);
    }
}
