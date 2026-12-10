<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * File/Media slice (SliceContract declaration 0.1.0):
 * media_records. Variants are child rows (parent_id). NO
 * cascade on delete: FKs are RESTRICT.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('media_records')) {
            Schema::create('media_records', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('owner_id')->index();
                $table->string('context_ref')->nullable();
                $table->unsignedBigInteger('parent_id')->nullable()->index();
                $table->string('kind')->nullable();
                $table->string('original_filename');
                $table->string('stored_path')->unique();
                $table->string('disk', 50);
                $table->string('mime_type', 100);
                $table->string('extension', 20);
                $table->unsignedBigInteger('size_bytes');
                $table->string('checksum', 64)->nullable();
                $table->string('status', 20)->default('ready');
                $table->unsignedBigInteger('revision')->default(1);
                $table->string('created_by');
                $table->string('updated_by');
                $table->timestamps();
                $table->foreign('owner_id')->references('id')->on('users')->restrictOnDelete();
                $table->foreign('parent_id')->references('id')->on('media_records')->restrictOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('media_records');
    }
};
