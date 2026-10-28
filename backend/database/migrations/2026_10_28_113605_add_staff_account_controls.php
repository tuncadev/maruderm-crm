<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $roots = DB::table('users')->join('team_user', 'users.id', '=', 'team_user.user_id')
            ->join('role_team', 'team_user.team_id', '=', 'role_team.team_id')
            ->join('roles', 'roles.id', '=', 'role_team.role_id')->where('roles.name', 'root')
            ->select('users.id', 'users.status')->distinct()->get();
        if ($roots->count() > 1 || ($roots->count() === 1 && $roots->first()->status !== 'active')) {
            throw new RuntimeException('Single-Root setup requires at most one existing, active Root.');
        }
        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('blocked_at')->nullable();
            $table->unsignedInteger('auth_version')->default(1);
            $table->softDeletes();
        });
        Schema::create('root_accounts', function (Blueprint $table): void {
            // The enum primary key has one possible value: the database permits one Root slot.
            $table->enum('slot', ['root'])->primary()->default('root');
            $table->foreignId('user_id')->unique()->constrained('users')->restrictOnDelete();
        });
        if ($roots->count() === 1) {
            DB::table('root_accounts')->insert(['slot' => 'root', 'user_id' => $roots->first()->id]);
        }
        Schema::create('staff_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('action', 50);
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_events');
        Schema::dropIfExists('root_accounts');
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['blocked_at', 'auth_version', 'deleted_at']);
        });
    }
};
