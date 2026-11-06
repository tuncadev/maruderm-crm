<?php

use App\OrderMirror;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        OrderMirror::assertDatabase();
        Schema::create('commerce_orders', function (Blueprint $table): void {
            $table->id();
            $table->string('scope', 64);
            $table->unsignedBigInteger('external_id');
            $table->timestamp('source_modified_at')->nullable();
            $table->longText('row_data');
            $table->longText('detail_data')->nullable();
            $table->timestamp('deleted_at')->nullable();
            $table->timestamp('checked_at');
            $table->timestamps();
            $table->unique(['scope', 'external_id']);
        });
        Schema::create('commerce_sync_states', function (Blueprint $table): void {
            $table->string('scope', 64)->primary();
            $table->timestamp('watermark')->nullable();
            $table->timestamp('window_start')->nullable();
            $table->timestamp('window_end')->nullable();
            $table->unsignedInteger('next_page')->default(1);
            $table->string('digest', 64)->default('');
            $table->string('previous_digest', 64)->nullable();
            $table->boolean('backfill_complete')->default(false);
            $table->timestamp('last_attempt_at')->nullable();
            $table->timestamp('last_success_at')->nullable();
            $table->string('last_error', 40)->nullable();
            $table->unsignedBigInteger('reconcile_after')->default(0);
            $table->unsignedBigInteger('revision')->default(0);
            $table->timestamps();
        });
        Schema::create('commerce_webhook_events', function (Blueprint $table): void {
            $table->id();
            $table->string('scope', 64);
            $table->string('event_key', 64);
            $table->unsignedBigInteger('external_id');
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('available_at');
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
            $table->unique(['scope', 'event_key']);
            $table->index(['scope', 'processed_at', 'available_at']);
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Order mirror data retention requires a separately approved removal plan.');
    }
};
