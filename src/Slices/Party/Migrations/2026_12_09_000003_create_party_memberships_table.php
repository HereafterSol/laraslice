<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Membership edges between parties (spec §4): typed, windowed,
 * revocable — revocation is a state on the row, never a delete.
 * Both party FKs are RESTRICT (P-I3).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('party_memberships')) {
            return;
        }

        Schema::create('party_memberships', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('container_party_id')->index();
            $table->unsignedBigInteger('member_party_id')->index();
            $table->string('relationship', 80)->index();
            $table->string('role_in_context')->nullable();
            $table->timestamp('valid_from')->nullable();
            $table->timestamp('valid_to')->nullable()->index();
            $table->string('status', 20)->default('active')->index();
            $table->string('granted_by');
            $table->timestamp('granted_at');
            $table->string('revoked_by')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->unsignedBigInteger('revision')->default(1);
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('container_party_id')->references('id')->on('parties')->restrictOnDelete();
            $table->foreign('member_party_id')->references('id')->on('parties')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('party_memberships');
    }
};
