<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('collaboration_tasks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('creator_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('assignee_id')->constrained('users')->restrictOnDelete();
            $table->uuid('request_key');
            $table->string('title', 180);
            $table->text('description');
            $table->string('subject', 20)->nullable();
            $table->string('custom_subject', 120)->nullable();
            $table->string('state', 20)->default('todo');
            $table->string('priority', 10)->default('normal');
            $table->date('due')->nullable();
            $table->json('order_reference')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->unique(['creator_id', 'request_key']);
            $table->index(['assignee_id', 'updated_at']);
        });
        Schema::create('collaboration_task_user', function (Blueprint $table): void {
            $table->foreignId('task_id')->constrained('collaboration_tasks')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->boolean('following')->default(false);
            $table->boolean('mentioned')->default(false);
            $table->primary(['task_id', 'user_id']);
            $table->index(['user_id', 'following', 'mentioned']);
        });
        Schema::create('collaboration_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('task_id')->constrained('collaboration_tasks')->cascadeOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('kind', 30);
            $table->json('payload')->nullable();
            $table->uuid('request_key')->nullable();
            $table->timestamps();
            $table->unique(['task_id', 'request_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('collaboration_events');
        Schema::dropIfExists('collaboration_task_user');
        Schema::dropIfExists('collaboration_tasks');
    }
};
