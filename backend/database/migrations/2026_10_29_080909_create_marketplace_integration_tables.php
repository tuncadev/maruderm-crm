<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketplace_profiles', function (Blueprint $table): void {
            $table->string('provider', 30)->primary();
            $table->text('api_documentation_url');
            $table->text('import_documentation_url');
            $table->json('url_checks')->nullable();
            $table->unsignedInteger('revision')->default(0);
            $table->timestamps();
        });
        Schema::create('marketplace_connections', function (Blueprint $table): void {
            $table->id();
            $table->string('provider', 30)->index();
            $table->string('client_label', 120);
            $table->string('seller_id', 128)->nullable();
            $table->text('api_key')->nullable();
            $table->string('status', 30)->default('not_tested');
            $table->json('checks')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
        });
        Schema::create('marketplace_resources', function (Blueprint $table): void {
            $table->id();
            $table->string('provider', 30)->index();
            $table->string('kind', 30);
            $table->string('title', 160);
            $table->text('content')->nullable();
            $table->text('source_url')->nullable();
            $table->string('version', 100)->nullable();
            $table->string('path')->nullable();
            $table->string('filename', 200)->nullable();
            $table->string('extension', 10)->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->string('status', 20)->default('draft');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketplace_resources');
        Schema::dropIfExists('marketplace_connections');
        Schema::dropIfExists('marketplace_profiles');
    }
};
