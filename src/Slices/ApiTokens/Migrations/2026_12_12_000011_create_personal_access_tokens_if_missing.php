<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * API Tokens slice: hosts that never published Sanctum's
 * migration have no personal_access_tokens table, so enabling
 * the slice gate 500ed the admin surface. Create Sanctum's
 * storage shape (plus the slice's revocation columns) when
 * missing; a host that already has the table is untouched.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('personal_access_tokens')) {
            // Table may have been created by Sanctum AFTER the
            // 2026_12_09 revocation migration already ran (and
            // no-oped), leaving revocation columns missing and
            // mobile APIs failing. Heal that ordering here.
            if (! Schema::hasColumn('personal_access_tokens', 'revoked_at')) {
                Schema::table('personal_access_tokens', function (Blueprint $table) {
                    $table->timestamp('revoked_at')->nullable();
                });
            }
            if (! Schema::hasColumn('personal_access_tokens', 'revoked_reason')) {
                Schema::table('personal_access_tokens', function (Blueprint $table) {
                    $table->string('revoked_reason', 30)->nullable();
                });
            }

            return;
        }

        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->morphs('tokenable');
            $table->string('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->string('revoked_reason', 30)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        // Only drop what this migration could have created is
        // unknowable after the fact; never destroy token rows
        // on rollback of a create-if-missing guard.
    }
};
