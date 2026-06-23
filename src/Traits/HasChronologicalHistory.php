<?php

namespace TawshiqulIslam\LlmFailover\Traits;

use Illuminate\Database\Eloquent\Relations\HasMany;

trait HasChronologicalHistory
{
    public function getChronologicalHistory(HasMany $relation, int $maxMessages = 20): array
    {
        $ids = (clone $relation->getQuery())
            ->orderByDesc('id')
            ->limit($maxMessages)
            ->pluck('id');

        if ($ids->isEmpty()) {
            return [];
        }

        return $relation->getRelated()
            ->newQuery()
            ->whereIn('id', $ids)
            ->orderBy('id', 'asc')
            ->get()
            ->map(fn ($msg) => [
                'role' => ($msg->direction ?? $msg->role) === 'inbound' ? 'user' : 'assistant',
                'content' => $msg->body ?? $msg->content ?? '',
            ])
            ->values()
            ->all();
    }
}