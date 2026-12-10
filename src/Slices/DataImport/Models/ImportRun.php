<?php

namespace LaraSlice\Slices\DataImport\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One import run = one dry-run or commit (DI declaration
 * 0.1.0). The DI-owned history record: definition, actor
 * stamps (C1), counts, and the full row-error report as JSON.
 * Imported rows themselves land in the TARGET slice's tables —
 * never in a parallel DI store.
 */
class ImportRun extends Model
{
    protected $table = 'import_runs';

    protected $fillable = [
        'definition', 'mode', 'total', 'valid', 'written',
        'skipped', 'updated', 'errors', 'revision',
        'created_by', 'updated_by',
    ];

    protected $casts = [
        'total' => 'integer',
        'valid' => 'integer',
        'written' => 'integer',
        'skipped' => 'integer',
        'updated' => 'integer',
        'revision' => 'integer',
        'errors' => 'array',
    ];
}
