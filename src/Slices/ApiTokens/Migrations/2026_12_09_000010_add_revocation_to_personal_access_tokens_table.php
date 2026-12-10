<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * API Tokens slice (SliceContract declaration 0.1.0, AT-R1):
 * extends Sanctum's personal_access_tokens with the declared
 * revocation state — revoked_at + revoked_reason. Revocation is
 * a state, never a delete (AT-R5): the row survives as history.
 * Additive and idempotent; no existing column is touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('personal_access_tokens')) {
            return;
        }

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
    }

    public function down(): void
    {
        if (! Schema::hasTable('personal_access_tokens')) {
            return;
        }

        $columns = array_values(array_filter(
            ['revoked_at', 'revoked_reason'],
            static fn (string $c) => Schema::hasColumn('personal_access_tokens', $c)
        ));

        if ($columns !== []) {
            Schema::table('personal_access_tokens', function (Blueprint $table) use ($columns) {
                $table->dropColumn($columns);
            });
        }
    }
};
