<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One seller account per login-based marketplace (Rozetka); username and password are encrypted at rest.
        Schema::create('marketplace_accounts', function (Blueprint $table): void {
            $table->string('provider', 30)->primary();
            $table->text('username')->nullable();
            $table->text('password')->nullable();
            $table->json('settings')->nullable();
            $table->string('status', 30)->default('not_tested');
            $table->json('checks')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->unsignedInteger('revision')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketplace_accounts');
    }
};
