<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * B12: add the declared Users lifecycle columns (SliceContract
 * slices/users spec.md §2/§3, schema.sql) to the shipped tables.
 *
 * Additive only: `status` already exists; this adds the revision
 * (R4), the transition stamp (status_actor / status_changed_at,
 * C5 rule 8), the set-once lifecycle instants (R9), the erasure
 * reference that survives purge (R7) and the profile row's own
 * revision. `identity_key` is the shipped `email` column; purge
 * (R7) must be able to NULL it — and the other principal payload
 * columns — so name / email / password become nullable here. A
 * purged tombstone is the only row that ever carries those NULLs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'revision')) {
                $table->integer('revision')->default(1);
            }
            if (! Schema::hasColumn('users', 'status_actor')) {
                $table->string('status_actor')->nullable();
            }
            if (! Schema::hasColumn('users', 'status_changed_at')) {
                $table->timestamp('status_changed_at')->nullable();
            }
            if (! Schema::hasColumn('users', 'invited_at')) {
                $table->timestamp('invited_at')->nullable();
            }
            if (! Schema::hasColumn('users', 'activated_at')) {
                $table->timestamp('activated_at')->nullable();
            }
            if (! Schema::hasColumn('users', 'anonymised_at')) {
                $table->timestamp('anonymised_at')->nullable();
            }
            if (! Schema::hasColumn('users', 'purged_at')) {
                $table->timestamp('purged_at')->nullable();
            }
            if (! Schema::hasColumn('users', 'erasure_entry_id')) {
                $table->unsignedBigInteger('erasure_entry_id')->nullable();
            }
        });

        Schema::table('users', function (Blueprint $table) {
            // R7 tombstones carry NULL payload; only a purged row may.
            $table->string('name')->nullable()->change();
            $table->string('email')->nullable()->change();
            $table->string('password')->nullable()->change();
        });

        if (Schema::hasTable('user_details') && ! Schema::hasColumn('user_details', 'revision')) {
            Schema::table('user_details', function (Blueprint $table) {
                $table->integer('revision')->default(1);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('user_details') && Schema::hasColumn('user_details', 'revision')) {
            Schema::table('user_details', function (Blueprint $table) {
                $table->dropColumn('revision');
            });
        }

        Schema::table('users', function (Blueprint $table) {
            $table->string('name')->nullable(false)->change();
            $table->string('email')->nullable(false)->change();
            $table->string('password')->nullable(false)->change();
        });

        Schema::table('users', function (Blueprint $table) {
            foreach (['revision', 'status_actor', 'status_changed_at', 'invited_at', 'activated_at', 'anonymised_at', 'purged_at', 'erasure_entry_id'] as $column) {
                if (Schema::hasColumn('users', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
