<?php

namespace App;

use App\Models\CollaborationTask;
use App\Models\User;

class TaskView
{
    public function __construct(private TaskAccess $access) {}

    public function render(CollaborationTask $task, User $viewer, bool $details = true, ?int $before = null): array
    {
        $task->loadMissing('participants.teams.roles');
        $events = $details ? $task->events()->when($before, fn ($query) => $query->where('id', '<', $before))->latest('id')->limit(51)->get() : collect();
        $hasEarlier = $events->count() > 50;
        $events = $events->take(50)->reverse()->values();
        $ids = collect([$task->creator_id, $task->assignee_id])->merge($task->participants->pluck('id'))->merge($events->pluck('actor_id'))
            ->merge($events->flatMap(fn ($event): array => [$event->payload['target'] ?? null, ...($event->payload['mentions'] ?? [])]))->filter()->unique();
        $people = User::withTrashed()->with('teams.roles')->whereIn('id', $ids)->get()->map(fn (User $user): array => $this->access->identity($user));
        $order = $this->access->administrator($viewer) ? $task->order_reference : null;

        return ['id' => $task->id, 'title' => $task->title, 'description' => $task->description, 'subject' => $task->subject,
            'customSubject' => $task->custom_subject, 'state' => $task->state, 'priority' => $task->priority, 'due' => $task->due?->format('Y-m-d') ?? '',
            'creator' => (string) $task->creator_id, 'assignee' => (string) $task->assignee_id, 'version' => $task->version,
            'order' => $order, 'hasOrder' => $task->order_reference !== null, 'related' => $order['number'] ?? '',
            'followers' => $task->participants->filter(fn (User $user): bool => (bool) $user->pivot->following)->pluck('id')->map(fn ($id): string => (string) $id)->values(),
            'mentionedMe' => $task->participants->contains(fn (User $user): bool => $user->id === $viewer->id && (bool) $user->pivot->mentioned),
            'events' => $events->map(fn ($event): array => ['id' => $event->id, 'actor' => (string) $event->actor_id, 'kind' => $event->kind,
                ...($event->payload ?? []), 'at' => $event->created_at->toIso8601String()]),
            'people' => $people, 'hasEarlier' => $hasEarlier];
    }
}
