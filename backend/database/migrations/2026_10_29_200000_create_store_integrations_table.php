<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per store platform; credentials and bank details are encrypted at rest.
        Schema::create('store_integrations', function (Blueprint $table): void {
            $table->string('provider', 30)->primary();
            $table->text('store_url')->nullable();
            $table->text('consumer_key')->nullable();
            $table->text('consumer_secret')->nullable();
            $table->text('webhook_secret')->nullable();
            $table->text('bank_accounts')->nullable();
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
        Schema::dropIfExists('store_integrations');
    }
};
