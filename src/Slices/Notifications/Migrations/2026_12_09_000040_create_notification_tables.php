<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Notifications slice (SliceContract declaration 0.1.0):
 * notifications + preferences + digest batches + stored
 * templates. NO cascade on delete: FKs are RESTRICT.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('notification_digest_batches')) {
            Schema::create('notification_digest_batches', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->unsignedInteger('count');
                $table->string('subject');
                $table->text('body');
                $table->string('status', 20)->default('sent');
                $table->unsignedBigInteger('revision')->default(1);
                $table->string('created_by');
                $table->string('updated_by');
                $table->timestamps();
                $table->foreign('user_id')->references('id')->on('users')->restrictOnDelete();
            });
        }
        if (! Schema::hasTable('notifications')) {
            Schema::create('notifications', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->string('type')->index();
                $table->string('channel', 10)->index();
                $table->string('subject');
                $table->text('body');
                $table->json('data')->nullable();
                $table->string('status', 20)->default('delivered')->index();
                $table->timestamp('read_at')->nullable();
                $table->unsignedBigInteger('digest_batch_id')->nullable()->index();
                $table->unsignedBigInteger('revision')->default(1);
                $table->string('created_by');
                $table->string('updated_by');
                $table->timestamps();
                $table->foreign('user_id')->references('id')->on('users')->restrictOnDelete();
                $table->foreign('digest_batch_id')->references('id')->on('notification_digest_batches')->restrictOnDelete();
            });
        }
        if (! Schema::hasTable('notification_preferences')) {
            Schema::create('notification_preferences', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->string('type');
                $table->string('channel', 10);
                $table->boolean('enabled')->default(true);
                $table->string('delivery', 10)->nullable();
                $table->unsignedBigInteger('revision')->default(1);
                $table->string('created_by');
                $table->string('updated_by');
                $table->timestamps();
                $table->unique(['user_id', 'type', 'channel']);
                $table->foreign('user_id')->references('id')->on('users')->restrictOnDelete();
            });
        }
        if (! Schema::hasTable('notification_templates')) {
            Schema::create('notification_templates', function (Blueprint $table) {
                $table->id();
                $table->string('key')->unique();
                $table->string('subject');
                $table->text('body');
                $table->unsignedBigInteger('revision')->default(1);
                $table->string('created_by');
                $table->string('updated_by');
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('notification_preferences');
        Schema::dropIfExists('notification_templates');
        Schema::dropIfExists('notification_digest_batches');
    }
};
