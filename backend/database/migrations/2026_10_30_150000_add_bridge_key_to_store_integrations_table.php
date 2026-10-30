<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Encrypted key for the read-only WordPress bridge mu-plugin.
        Schema::table('store_integrations', function (Blueprint $table): void {
            $table->text('bridge_key')->nullable()->after('webhook_secret');
        });
    }

    public function down(): void
    {
        Schema::table('store_integrations', function (Blueprint $table): void {
            $table->dropColumn('bridge_key');
        });
    }
};
