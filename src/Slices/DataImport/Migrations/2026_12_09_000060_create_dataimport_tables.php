<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Data Import slice (SliceContract declaration 0.1.0):
 * import_runs — the DI-owned import history. Imported rows
 * land in the target slice's own tables; no parallel store.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('import_runs')) {
            Schema::create('import_runs', function (Blueprint $table) {
                $table->id();
                $table->string('definition');
                $table->string('mode', 20);
                $table->unsignedBigInteger('total')->default(0);
                $table->unsignedBigInteger('valid')->default(0);
                $table->unsignedBigInteger('written')->default(0);
                $table->unsignedBigInteger('skipped')->default(0);
                $table->unsignedBigInteger('updated')->default(0);
                $table->json('errors')->nullable();
                $table->unsignedBigInteger('revision')->default(1);
                $table->string('created_by');
                $table->string('updated_by');
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('import_runs');
    }
};
