<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The 1:1 principal <-> Person party link (P-I2). Both columns
 * unique; both FKs RESTRICT — deleting a user or a party can never
 * silently cascade through the identity link (P-I3).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('party_principals')) {
            return;
        }

        Schema::create('party_principals', function (Blueprint $table) {
            $table->unsignedBigInteger('party_id')->primary();
            $table->unsignedBigInteger('principal_id')->unique();
            $table->unsignedBigInteger('revision')->default(1);
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('party_id')->references('id')->on('parties')->restrictOnDelete();
            $table->foreign('principal_id')->references('id')->on('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('party_principals');
    }
};
