<?php

namespace App;

use App\Models\CollaborationTask;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class TaskWorkflow
{
    public function __construct(private TaskAccess $access, private TaskOrderReference $orders) {}

    public function create(User $actor, array $data): CollaborationTask
    {
        $existing = CollaborationTask::where('creator_id', $actor->id)->where('request_key', $data['request_key'])->first();
        if ($existing) {
            return $existing;
        }
        $order = $this->orders->resolve($actor, $data['order'] ?? null);

        return DB::transaction(function () use ($actor, $data, $order): CollaborationTask {
            $this->access->activeUser($data['assignee_id']);
            $task = CollaborationTask::firstOrCreate(['creator_id' => $actor->id, 'request_key' => $data['request_key']], [
                'assignee_id' => $data['assignee_id'], 'title' => trim($data['title']), 'description' => $data['description'] ?? '',
                'subject' => $data['subject'] ?? null, 'custom_subject' => ($data['subject'] ?? null) === 'custom' ? trim($data['custom_subject']) : null,
                'due' => $data['due'] ?? null, 'priority' => $data['priority'], 'state' => 'todo', 'order_reference' => $order,
            ]);
            if ($task->wasRecentlyCreated) {
                $this->participant($task, $actor->id, ['following' => true]);
                $this->event($task, $actor, 'created');
            }

            return $task->refresh();
        });
    }

    public function update(User $actor, int $id, array $data): CollaborationTask
    {
        return DB::transaction(function () use ($actor, $id, $data): CollaborationTask {
            $task = $this->locked($actor, $id, $data['version']);
            if (isset($data['assignee_id']) && $data['assignee_id'] !== $task->assignee_id) {
                $target = $this->access->activeUser($data['assignee_id']);
                $this->participant($task, $task->assignee_id, ['following' => true]);
                $task->assignee_id = $target->id;
                $note = trim($data['handoff_note'] ?? '');
                $this->event($task, $actor, $note !== '' ? 'handedEvent' : 'assignedEvent', ['target' => (string) $target->id, ...($note !== '' ? ['text' => $note] : [])]);
            }
            if (isset($data['state']) && $data['state'] !== $task->state) {
                $task->state = $data['state'];
                $this->event($task, $actor, 'statusEvent', ['state' => $task->state]);
            }
            $task->version++;
            $task->save();

            return $task;
        });
    }

    public function follow(User $actor, int $id, array $data): CollaborationTask
    {
        return DB::transaction(function () use ($actor, $id, $data): CollaborationTask {
            $task = $this->locked($actor, $id, $data['version']);
            $data['following'] = (bool) $data['following'];
            $current = $task->participants()->where('users.id', $actor->id)->first()?->pivot->following ?? false;
            if ((bool) $current !== $data['following']) {
                $this->participant($task, $actor->id, ['following' => $data['following']]);
                $this->event($task, $actor, $data['following'] ? 'followedEvent' : 'unfollowedEvent');
                $task->version++;
                $task->save();
            }

            return $task;
        });
    }

    public function comment(User $actor, int $id, array $data): CollaborationTask
    {
        return DB::transaction(function () use ($actor, $id, $data): CollaborationTask {
            $task = $this->access->task($actor, $id, true);
            if ($task->events()->where('request_key', $data['request_key'])->where('actor_id', $actor->id)->exists()) {
                return $task;
            }
            abort_if($task->version !== $data['version'], 409, 'task_changed');
            $text = trim($data['text']);
            $directory = $this->access->directory()->keyBy('username');
            preg_match_all('/(?<![a-z0-9_.-])@([a-z0-9][a-z0-9._-]*)/i', $text, $matches);
            $mentioned = collect($matches[1])->map(function (string $name) use ($directory): ?User {
                $name = strtolower($name);

                return $directory->get($name) ?? $directory->get(rtrim($name, '.'));
            })->filter()->unique('id')->values();
            foreach ($mentioned as $user) {
                $this->participant($task, $user->id, ['mentioned' => true]);
            }
            $this->event($task, $actor, 'commentedEvent', ['text' => $text, 'mentions' => $mentioned->map(fn (User $user): string => (string) $user->id)->values()->all()], $data['request_key']);
            $task->version++;
            $task->save();

            return $task;
        });
    }

    private function locked(User $actor, int $id, int $version): CollaborationTask
    {
        $task = $this->access->task($actor, $id, true);
        abort_if($task->version !== $version, 409, 'task_changed');

        return $task;
    }

    private function participant(CollaborationTask $task, int $id, array $flags): void
    {
        $task->participants()->syncWithoutDetaching([$id => $flags]);
    }

    private function event(CollaborationTask $task, User $actor, string $kind, array $payload = [], ?string $key = null): void
    {
        $task->events()->create(['actor_id' => $actor->id, 'kind' => $kind, 'payload' => $payload, 'request_key' => $key]);
    }
}
