<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Root-only recorded activity. Payloads, credentials and AI conversation text are never returned. */
class AuditController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate(['page' => ['sometimes', 'integer', 'min:1', 'max:100000']]);
        $page = DB::table('staff_events as events')->leftJoin('users as actors', 'events.actor_id', '=', 'actors.id')
            ->leftJoin('users as targets', 'events.user_id', '=', 'targets.id')->orderByDesc('events.id')
            ->select(['events.id', 'events.action', 'events.created_at', 'actors.username as actor', 'targets.username as target'])->paginate(50);

        return response()->json(['events' => $page->items(), 'page' => $page->currentPage(), 'lastPage' => $page->lastPage(), 'total' => $page->total()]);
    }
}
