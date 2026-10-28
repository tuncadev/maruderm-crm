<?php

namespace App\Http\Controllers;

use App\ManageStaffUsers;
use App\Models\StaffRequest;
use App\Models\Team;
use App\Models\User;
use App\PasswordLinks;
use App\RoleName;
use App\StaffUserInput;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StaffRequestController extends Controller
{
    public function mine(Request $request): JsonResponse
    {
        return response()->json(StaffRequest::where('requester_id', $request->user()->id)->latest()->get());
    }

    public function teams(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasRole(RoleName::Administrator), 403);

        return response()->json(Team::whereDoesntHave('roles', fn ($query) => $query->where('name', 'root'))->with('roles:id,name')->get(['id', 'name', 'slug']));
    }

    public function store(Request $request, StaffUserInput $input, ManageStaffUsers $manager): JsonResponse
    {
        $data = $request->validate(['kind' => ['required', Rule::in(['removal', 'create_user'])], 'reason' => ['required', 'string', 'max:2000']]);
        $user = $request->user();
        if ($data['kind'] === 'removal') {
            if ($user->isRootAccount()) {
                throw ValidationException::withMessages(['account' => 'root_protected']);
            }
            $payload = null;
            $key = 'removal:'.$user->id;
            $target = $user->id;
        } else {
            abort_unless($user->hasRole(RoleName::Administrator), 403);
            $payload = $input->validate($request, creationRequest: true);
            $manager->assertTeams($payload['team_ids']);
            $payload = Arr::only($payload, ['name', 'username', 'email', 'phone', 'locale', 'timezone', 'team_ids']);
            $key = 'create:'.hash('sha256', $payload['email']);
            $target = null;
        }
        try {
            $ticket = StaffRequest::create(['requester_id' => $user->id, 'target_user_id' => $target,
                'kind' => $data['kind'], 'reason' => $data['reason'], 'payload' => $payload, 'open_key' => $key]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['request' => 'request_pending']);
        }

        return response()->json($ticket->refresh(), 201);
    }

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['status' => ['nullable', Rule::in(['pending', 'approved', 'rejected'])]]);
        $page = StaffRequest::with('requester:id,name,username', 'requester.teams.roles', 'target:id,name,username')->where('status', $data['status'] ?? 'pending')->latest()->paginate(25);

        $teams = Team::with('roles')->get()->keyBy('id');
        $tickets = collect($page->items())->map(function (StaffRequest $ticket) use ($teams): array {
            $data = $ticket->toArray();
            // Explicit identity projection keeps unrelated user/team fields private.
            $data['requester'] = $ticket->requester ? [
                ...$ticket->requester->only(['id', 'name', 'username']),
                'roles' => $ticket->requester->inheritedRoleNames(),
            ] : null;
            $data['requestedRoles'] = collect($ticket->payload['team_ids'] ?? [])
                ->flatMap(fn ($id) => $teams->get($id)?->roles->pluck('name') ?? [])
                ->unique()->values()->all();

            return $data;
        });

        return response()->json(['requests' => $tickets, 'page' => $page->currentPage(), 'lastPage' => $page->lastPage(), 'total' => $page->total()]);
    }

    public function review(Request $request, int $requestId, StaffUserInput $input, ManageStaffUsers $manager, PasswordLinks $links): JsonResponse
    {
        $data = $request->validate(['password' => ['prohibited'], 'password_confirmation' => ['prohibited'], 'decision' => ['required', Rule::in(['approve', 'reject'])], 'review_note' => ['nullable', 'string', 'max:2000']]);
        $ticket = DB::transaction(function () use ($request, $requestId, $data, $input, $manager, $links): StaffRequest {
            $ticket = StaffRequest::whereKey($requestId)->lockForUpdate()->firstOrFail();
            if ($ticket->status !== 'pending') {
                throw ValidationException::withMessages(['request' => 'request_reviewed']);
            }
            if ($data['decision'] === 'approve') {
                if ($ticket->kind === 'removal') {
                    $manager->status($request->user(), User::withTrashed()->findOrFail($ticket->target_user_id), 'remove', $data['review_note'] ?? $ticket->reason);
                } else {
                    $links->ensureReady();
                    $request->replace($ticket->payload);
                    $user = $manager->create($request->user(), $input->validate($request));
                    $ticket->target_user_id = $user->id;
                }
            }
            $ticket->status = $data['decision'] === 'approve' ? 'approved' : 'rejected';
            $ticket->reviewed_by = $request->user()->id;
            $ticket->reviewed_at = now();
            $ticket->review_note = $data['review_note'] ?? null;
            $ticket->open_key = null;
            $ticket->save();

            return $ticket;
        });

        $delivery = $ticket->kind === 'create_user' && $ticket->status === 'approved'
            ? $links->send(User::findOrFail($ticket->target_user_id)) : null;

        return response()->json([...$ticket->toArray(), 'passwordLink' => $delivery]);
    }
}
