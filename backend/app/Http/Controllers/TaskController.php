<?php

namespace App\Http\Controllers;

use App\TaskAccess;
use App\TaskView;
use App\TaskWorkflow;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TaskController extends Controller
{
    public function __construct(private TaskAccess $access, private TaskView $view, private TaskWorkflow $workflow) {}

    public function people(): JsonResponse
    {
        return response()->json($this->access->directory()->map(fn ($user): array => $this->access->identity($user)));
    }

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['page' => ['sometimes', 'integer', 'min:1', 'max:100000'],
            'scope' => ['sometimes', Rule::in(['all', 'mine', 'assigned', 'following', 'mentioned'])],
            'search' => ['nullable', 'string', 'max:180'], 'assignee_id' => ['nullable', 'integer', 'min:1']]);
        $actor = $request->user();
        $query = $this->access->visible($actor);
        $scope = $data['scope'] ?? 'all';
        if ($scope === 'mine' || $scope === 'assigned') {
            $query->where($scope === 'mine' ? 'assignee_id' : 'creator_id', $actor->id);
        } elseif ($scope === 'following' || $scope === 'mentioned') {
            $query->whereHas('participants', fn (Builder $users) => $users->where('users.id', $actor->id)->where($scope === 'following' ? 'following' : 'mentioned', true));
        }
        if (! empty($data['assignee_id'])) {
            $query->where('assignee_id', $data['assignee_id']);
        }
        if (! empty($data['search'])) {
            $search = '%'.$data['search'].'%';
            $query->where(function (Builder $query) use ($search, $actor): void {
                $query->where('title', 'like', $search)->orWhere('description', 'like', $search)->orWhere('custom_subject', 'like', $search);
                if ($this->access->administrator($actor)) {
                    $query->orWhere('order_reference->number', 'like', $search);
                }
            });
        }
        $page = $query->latest('updated_at')->latest('id')->paginate(40);

        return response()->json(['tasks' => collect($page->items())->map(fn ($task): array => $this->view->render($task, $actor, false)),
            'page' => $page->currentPage(), 'lastPage' => $page->lastPage(), 'total' => $page->total()]);
    }

    public function show(Request $request, int $taskId): JsonResponse
    {
        $data = $request->validate(['before' => ['sometimes', 'integer', 'min:1']]);

        return response()->json($this->view->render($this->access->task($request->user(), $taskId), $request->user(), true, $data['before'] ?? null));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'request_key' => ['required', 'uuid'], 'title' => ['required', 'string', 'max:180'], 'description' => ['nullable', 'string', 'max:3000'],
            'assignee_id' => ['required', 'integer', 'min:1'], 'priority' => ['required', Rule::in(['normal', 'high'])],
            'due' => ['nullable', 'date_format:Y-m-d'], 'subject' => ['nullable', Rule::in(['order', 'delivery', 'payment', 'stock', 'customer', 'general', 'custom'])],
            'custom_subject' => ['required_if:subject,custom', 'nullable', 'string', 'max:120'],
            'order' => ['nullable', 'array:id,source,account'], 'order.id' => ['required_with:order', 'string', 'regex:/^[A-Za-z0-9_-]{1,40}$/'],
            'order.source' => ['required_with:order', Rule::in(['woocommerce', 'prom', 'rozetka', 'eva', 'kasta'])],
            'order.account' => ['required_if:order.source,prom', 'nullable', 'integer', 'min:1'],
        ]);
        if (isset($data['order']) && in_array($data['order']['source'], ['woocommerce', 'prom', 'rozetka'], true)) {
            abort_unless(ctype_digit($data['order']['id']), 422);
        }
        $task = $this->workflow->create($request->user(), $data);

        return response()->json($this->view->render($task, $request->user()), 201);
    }

    public function update(Request $request, int $taskId): JsonResponse
    {
        $data = $request->validate(['version' => ['required', 'integer', 'min:1'], 'assignee_id' => ['sometimes', 'integer', 'min:1'],
            'state' => ['sometimes', Rule::in(['todo', 'progress', 'review', 'done'])],
            'handoff_note' => ['sometimes', 'required', 'string', 'max:3000']]);
        if (isset($data['handoff_note'])) {
            $request->validate(['assignee_id' => ['required', 'integer', 'min:1']]);
        }

        return response()->json($this->view->render($this->workflow->update($request->user(), $taskId, $data), $request->user()));
    }

    public function follow(Request $request, int $taskId): JsonResponse
    {
        $data = $request->validate(['version' => ['required', 'integer', 'min:1'], 'following' => ['required', 'boolean']]);

        return response()->json($this->view->render($this->workflow->follow($request->user(), $taskId, $data), $request->user()));
    }

    public function comment(Request $request, int $taskId): JsonResponse
    {
        $data = $request->validate(['version' => ['required', 'integer', 'min:1'], 'request_key' => ['required', 'uuid'], 'text' => ['required', 'string', 'max:3000']]);

        return response()->json($this->view->render($this->workflow->comment($request->user(), $taskId, $data), $request->user()));
    }
}
