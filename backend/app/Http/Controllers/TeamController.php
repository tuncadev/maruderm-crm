<?php

namespace App\Http\Controllers;

use App\Models\Team;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TeamController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(Team::with('roles')->withCount('users')->orderBy('id')->get()->map(fn (Team $team) => $this->summary($team)));
    }

    public function show(Team $team): JsonResponse
    {
        return response()->json($this->details($team));
    }

    public function mine(Request $request): JsonResponse
    {
        return response()->json($request->user()->teams()->with('roles')->withCount('users')->get()->map(fn (Team $team) => $this->details($team)));
    }

    /** @return array<string, mixed> */
    private function summary(Team $team): array
    {
        return [
            'id' => $team->id, 'slug' => $team->slug, 'name' => $team->name,
            'description' => $team->description, 'roles' => $team->roles->pluck('name')->values()->all(),
            'membersCount' => $team->users_count ?? $team->users()->count(),
        ];
    }

    /** @return array<string, mixed> */
    private function details(Team $team): array
    {
        $team->loadMissing('roles');

        return [...$this->summary($team), 'members' => $team->users()->with('teams.roles')
            ->orderBy('name')->get(['users.id', 'name', 'username', 'email', 'status', 'blocked_at', 'avatar_path'])
            ->map(fn ($user) => [...$user->only(['id', 'name', 'username', 'email']), 'roles' => $user->inheritedRoleNames(), 'status' => $user->blocked_at ? 'blocked' : $user->status, 'avatarUrl' => $user->avatarUrl()])->all()];
    }
}
