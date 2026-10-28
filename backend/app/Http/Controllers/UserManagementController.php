<?php

namespace App\Http\Controllers;

use App\Http\Resources\StaffUserResource;
use App\ManageStaffUsers;
use App\Models\User;
use App\PasswordLinks;
use App\StaffUserInput;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class UserManagementController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['search' => ['nullable', 'string', 'max:100']]);
        $query = User::withTrashed()->with('teams.roles')->orderBy('id');
        if ($search = trim($data['search'] ?? '')) {
            $query->where(fn ($query) => $query->where('name', 'like', '%'.$search.'%')
                ->orWhere('username', 'like', '%'.$search.'%')->orWhere('email', 'like', '%'.$search.'%'));
        }
        $page = $query->paginate(25);

        return response()->json(['users' => StaffUserResource::collection($page->items())->resolve(),
            'page' => $page->currentPage(), 'lastPage' => $page->lastPage(), 'total' => $page->total()]);
    }

    public function store(Request $request, StaffUserInput $input, ManageStaffUsers $manager, PasswordLinks $links): JsonResponse
    {
        $data = $input->validate($request);
        $links->ensureReady();
        $user = $manager->create($request->user(), $data);
        $delivery = $links->send($user);

        return response()->json([...(new StaffUserResource($user))->resolve(), 'passwordLink' => $delivery], 201);
    }

    public function update(Request $request, User $user, StaffUserInput $input, ManageStaffUsers $manager): JsonResponse
    {
        $user = $manager->update($request->user(), $user, $input->validate($request, $user));

        return response()->json((new StaffUserResource($user))->resolve());
    }

    public function status(Request $request, int $userId, ManageStaffUsers $manager): JsonResponse
    {
        $data = $request->validate(['action' => ['required', Rule::in(['activate', 'disable', 'block', 'remove'])], 'reason' => ['nullable', 'string', 'max:2000']]);
        $user = $manager->status($request->user(), User::withTrashed()->findOrFail($userId), $data['action'], $data['reason'] ?? null);

        return response()->json((new StaffUserResource($user))->resolve());
    }
}
