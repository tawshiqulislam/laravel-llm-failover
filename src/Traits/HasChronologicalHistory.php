<?php

namespace TawshiqulIslam\LlmFailover\Traits;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use InvalidArgumentException;

trait HasChronologicalHistory
{
    /**
     * Build an LLM-ready history from the most recent messages of a relation,
     * returned in chronological order. The related primary key is used as a
     * deterministic tie-breaker when a custom order column contains duplicate
     * values.
     *
     * @param  string  $orderColumn  Column that defines message order. Defaults
     *                               to "id", which suits auto-incrementing keys;
     *                               pass a monotonic sequence column for UUID
     *                               primary keys when exact order matters.
     * @template TRelatedModel of Model
     * @template TDeclaringModel of Model
     * @param  HasMany<TRelatedModel, TDeclaringModel>  $relation
     * @return array<int, array{role: string, content: string}>
     */
    public function getChronologicalHistory(HasMany $relation, int $maxMessages = 20, string $orderColumn = 'id'): array
    {
        if ($maxMessages < 1) {
            throw new InvalidArgumentException('The history message limit must be at least 1.');
        }

        $related = $relation->getRelated();
        $keyName = $related->getKeyName();

        $latestRelation = clone $relation;
        $latestRelation->getQuery()->reorder($orderColumn, 'desc');

        if ($orderColumn !== $keyName) {
            $latestRelation->orderByDesc($keyName);
        }

        $keys = $latestRelation
            ->limit($maxMessages)
            ->pluck($related->qualifyColumn($keyName));

        if ($keys->isEmpty()) {
            return [];
        }

        $historyRelation = clone $relation;
        $historyRelation->whereKey($keys->all());
        $historyRelation->getQuery()->reorder($orderColumn);

        if ($orderColumn !== $keyName) {
            $historyRelation->orderBy($keyName);
        }

        return $historyRelation->get()
            ->map(fn (Model $message): array => [
                'role' => $this->resolveHistoryRole($message),
                'content' => (string) ($message->getAttribute('body') ?? $message->getAttribute('content') ?? ''),
            ])
            ->values()
            ->all();
    }

    /**
     * Map a message model onto the "user" / "assistant" roles the drivers
     * expect. A "direction" column (inbound/outbound) takes precedence;
     * otherwise a "role" column is consulted.
     */
    protected function resolveHistoryRole(Model $message): string
    {
        $direction = $message->getAttribute('direction');

        if ($direction !== null) {
            return strtolower((string) $direction) === 'inbound' ? 'user' : 'assistant';
        }

        $role = strtolower((string) ($message->getAttribute('role') ?? ''));

        return in_array($role, ['user', 'inbound', 'human', 'customer'], true) ? 'user' : 'assistant';
    }
}
