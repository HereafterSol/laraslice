<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Multi-server worker lease, graceful drain control, and transactional outbox
 * tables backed purely by the shared application database (D19 / QueuesJobs).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('laraslice_job_leases')) {
            Schema::create('laraslice_job_leases', function (Blueprint $table) {
                $table->id();
                $table->string('job_key', 191)->unique();
                $table->string('job_class', 255);
                $table->string('queue', 100)->default('default')->index();
                $table->json('payload');
                $table->string('status', 32)->default('queued')->index();
                $table->string('lease_owner', 191)->nullable()->index();
                $table->string('lease_token', 64)->nullable()->index();
                $table->timestamp('lease_expires_at')->nullable()->index();
                $table->timestamp('heartbeat_at')->nullable();
                $table->unsignedInteger('attempts')->default(0);
                $table->unsignedInteger('max_attempts')->default(3);
                $table->text('last_error')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('laraslice_worker_control')) {
            Schema::create('laraslice_worker_control', function (Blueprint $table) {
                $table->string('worker_name', 120)->primary();
                $table->boolean('drain_requested')->default(false);
                $table->string('updated_by', 191)->nullable();
                $table->timestamp('updated_at')->nullable();
            });
        }

        if (! Schema::hasTable('laraslice_job_outbox')) {
            Schema::create('laraslice_job_outbox', function (Blueprint $table) {
                $table->id();
                $table->string('idempotency_key', 191)->nullable()->unique();
                $table->string('aggregate_type', 120)->nullable()->index();
                $table->string('aggregate_id', 120)->nullable()->index();
                $table->string('event_type', 120)->index();
                $table->string('job_class', 255);
                $table->string('queue', 100)->default('default');
                $table->json('payload');
                $table->string('status', 32)->default('pending')->index();
                $table->unsignedInteger('attempts')->default(0);
                $table->timestamp('dispatched_at')->nullable();
                $table->text('last_error')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('laraslice_job_outbox');
        Schema::dropIfExists('laraslice_worker_control');
        Schema::dropIfExists('laraslice_job_leases');
    }
};
