<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Owner request 2026-11-01: a Checkbox receipt attached by hand to an order the automatic match missed.
        // CRM-only data; nothing is written to the store, the marketplaces or Checkbox.
        Schema::create('order_fiscal_links', function (Blueprint $table): void {
            $table->id();
            $table->string('order_key', 80)->unique();
            $table->string('fiscal_code', 64)->unique();
            $table->decimal('receipt_total', 12, 2)->nullable();
            $table->timestamp('receipt_date')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_fiscal_links');
    }
};
