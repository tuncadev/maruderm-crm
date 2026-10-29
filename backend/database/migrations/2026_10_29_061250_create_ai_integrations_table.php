<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_integrations', function (Blueprint $table): void {
            $table->string('provider', 30)->primary();
            $table->boolean('enabled')->default(false);
            $table->text('api_key')->nullable();
            $table->json('settings');
            $table->unsignedInteger('revision')->default(0);
            $table->string('test_status', 30)->default('untested');
            $table->timestamp('last_tested_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_integrations');
    }
};
