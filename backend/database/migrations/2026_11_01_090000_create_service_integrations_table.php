<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One account per delivery or fiscal provider (Meest, Ukrposhta, Checkbox, Vchasno). Every credential is encrypted at rest.
        Schema::create('service_integrations', function (Blueprint $table): void {
            $table->string('provider', 30)->primary();
            $table->text('credentials')->nullable();
            $table->string('status', 30)->default('not_tested');
            $table->json('checks')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->unsignedInteger('revision')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_integrations');
    }
};
