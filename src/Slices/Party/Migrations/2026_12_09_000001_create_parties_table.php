<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Party slice (SliceContract declaration 0.1.0): the identity
 * root. Additive and inert — the tables change no Users behaviour
 * until the Party domain is activated (spec §6, Mode A/B).
 *
 * NO cascade on delete, ever: a party is an identity root and is
 * removed only through its lifecycle (deactivate → anonymise →
 * gated purge). Every FK here is RESTRICT (P-I3).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('parties')) {
            return;
        }

        Schema::create('parties', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20)->index();
            $table->string('subtype', 60)->nullable();
            $table->string('name');
            $table->string('status', 20)->default('active')->index();
            $table->boolean('is_tenant')->default(false)->index();
            $table->string('status_actor')->nullable();
            $table->timestamp('status_changed_at')->nullable();
            $table->timestamp('anonymised_at')->nullable();
            $table->timestamp('purged_at')->nullable();
            $table->unsignedBigInteger('revision')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('parties');
    }
};
