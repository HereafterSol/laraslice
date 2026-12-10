<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * File/Media slice (SliceContract declaration 0.2.0, FM-R11):
 * measured pixel dimensions for raster images. Nullable —
 * null when unknown or not applicable.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('media_records') && ! Schema::hasColumn('media_records', 'width')) {
            Schema::table('media_records', function (Blueprint $table) {
                $table->unsignedInteger('width')->nullable();
                $table->unsignedInteger('height')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('media_records') && Schema::hasColumn('media_records', 'width')) {
            Schema::table('media_records', function (Blueprint $table) {
                $table->dropColumn(['width', 'height']);
            });
        }
    }
};
