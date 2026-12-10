<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Quarantine store for imported credential verifiers that are below
 * the hash floor or outside the registry's accepted set but whose
 * algorithm is on the source's declared accept-list (P-BROWNFIELD
 * B8). Verify-only: rows here are presented against exactly once, at
 * login, so they can be re-derived at the current floor (B9); after
 * the source's sunset instant they must not verify at all (B10).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('laraslice_quarantined_verifiers')) {
            Schema::create('laraslice_quarantined_verifiers', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('user_id')->index();
                $table->text('verifier');
                $table->string('algorithm', 50);
                $table->string('source')->nullable()->index();
                $table->timestamp('sunset_at')->nullable();
                $table->timestamp('created_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('laraslice_quarantined_verifiers');
    }
};
