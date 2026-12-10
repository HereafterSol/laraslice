<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Webhooks slice (SliceContract declaration 0.1.0): endpoints +
 * deliveries. NO cascade on delete: FKs are RESTRICT; endpoints
 * are removed through disable/soft-delete only (WH-I2).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('webhook_endpoints')) {
            Schema::create('webhook_endpoints', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->string('url');
                $table->text('secret_encrypted');
                $table->string('secret_hash', 64);
                $table->json('events');
                $table->string('status', 20)->default('active')->index();
                $table->unsignedBigInteger('revision')->default(1);
                $table->string('created_by');
                $table->string('updated_by');
                $table->timestamps();
                $table->softDeletes();
                $table->foreign('user_id')->references('id')->on('users')->restrictOnDelete();
            });
        }
        if (! Schema::hasTable('webhook_deliveries')) {
            Schema::create('webhook_deliveries', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('endpoint_id')->index();
                $table->string('event')->index();
                $table->text('payload');
                $table->string('idempotency_key');
                $table->unsignedInteger('attempts')->default(0);
                $table->timestamp('next_attempt_at')->nullable();
                $table->string('status', 20)->default('pending')->index();
                $table->integer('response_code')->nullable();
                $table->text('response_excerpt')->nullable();
                $table->string('signature', 64);
                $table->bigInteger('signature_timestamp');
                $table->unsignedBigInteger('revision')->default(1);
                $table->string('created_by');
                $table->string('updated_by');
                $table->timestamps();
                $table->unique(['endpoint_id', 'idempotency_key']);
                $table->foreign('endpoint_id')->references('id')->on('webhook_endpoints')->restrictOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_deliveries');
        Schema::dropIfExists('webhook_endpoints');
    }
};
