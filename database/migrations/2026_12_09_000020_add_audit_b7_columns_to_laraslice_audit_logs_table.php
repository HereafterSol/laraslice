<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Audit slice B7 (SliceContract audit declaration): additive
 * columns on the existing laraslice_audit_logs table —
 * `actor` (C1 canonical stamp), `scope` (C7), `origin`/`source`
 * (B12/B13 provenance; imported entries keep legacy actor form),
 * and `prev_hash`/`entry_hash` (runtime-layer tamper-evidence
 * chain over local entries). No existing column is touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('laraslice_audit_logs')) {
            return;
        }

        Schema::table('laraslice_audit_logs', function (Blueprint $table) {
            if (! Schema::hasColumn('laraslice_audit_logs', 'actor')) {
                $table->string('actor')->nullable()->index();
            }
            if (! Schema::hasColumn('laraslice_audit_logs', 'scope')) {
                $table->string('scope')->nullable()->index();
            }
            if (! Schema::hasColumn('laraslice_audit_logs', 'origin')) {
                $table->string('origin')->default('local')->index();
            }
            if (! Schema::hasColumn('laraslice_audit_logs', 'source')) {
                $table->string('source')->nullable();
            }
            if (! Schema::hasColumn('laraslice_audit_logs', 'prev_hash')) {
                $table->string('prev_hash', 64)->nullable();
            }
            if (! Schema::hasColumn('laraslice_audit_logs', 'entry_hash')) {
                $table->string('entry_hash', 64)->nullable()->index();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('laraslice_audit_logs')) {
            return;
        }

        Schema::table('laraslice_audit_logs', function (Blueprint $table) {
            foreach (['actor', 'scope', 'origin', 'source', 'prev_hash', 'entry_hash'] as $column) {
                if (Schema::hasColumn('laraslice_audit_logs', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
