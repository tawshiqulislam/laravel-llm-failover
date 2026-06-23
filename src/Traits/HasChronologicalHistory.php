<?php

namespace TawshiqulIslam\LlmFailover\Traits;

use Illuminate\Database\Eloquent\Relations\HasMany;

trait HasChronologicalHistory
{
    /**
     * Resolves the UUID/same-second timestamp timeline scramble via a clean two-step SQL pluck lookup.
     */
    public function getChronologicalHistory(HasMany $relation, int $maxMessages = 20): array
    {
        $ids = $relation->orderBy('id', 'desc')
            ->limit($maxMessages)
            ->pluck('id');

        return $relation->whereIn('id', $ids)
            ->orderBy('id', 'asc')
            ->get()
            ->map(fn ($msg) => [
                'role' => $msg->direction === 'inbound' || $msg->role === 'user' ? 'user' : 'assistant',
                'content' => $msg->body ?? $msg->content,
            ])
            ->all();
    }
}