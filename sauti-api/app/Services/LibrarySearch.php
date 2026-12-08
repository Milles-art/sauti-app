<?php

namespace App\Services;

use App\Models\SavedItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Full-text search across saved items: title, creator, excerpt, article/PDF
 * text and transcripts. Uses SQLite FTS5 when available (development) and a
 * parameterised LIKE fallback on other databases. Returns matching item ids
 * ranked by relevance, newest first as the tiebreaker (calm, chronological).
 */
class LibrarySearch
{
    public const MAX_QUERY = 200;

    /**
     * @return array<int, float> item id => relevance score
     */
    public function search(int $userId, string $query, array $filters = []): array
    {
        $query = trim(mb_substr($query, 0, self::MAX_QUERY));
        if ($query === '') {
            return [];
        }

        return DB::connection()->getDriverName() === 'sqlite'
            ? $this->fts($userId, $query, $filters)
            : $this->fallback($userId, $query, $filters);
    }

    /** @return array<int, float> */
    private function fts(int $userId, string $query, array $filters): array
    {
        $terms = $this->terms($query);
        if ($terms === []) {
            return [];
        }

        // Quote each term and add prefix matching: "algor" finds "algorithms".
        // Quoting neutralises FTS operators so user input cannot alter the query.
        $match = implode(' AND ', array_map(fn (string $term) => '"'.$term.'"*', $terms));

        try {
            $rows = DB::select(<<<'SQL'
                SELECT s.id AS id, bm25(saved_item_search) AS score
                FROM saved_item_search
                JOIN saved_items s ON s.id = saved_item_search.rowid
                WHERE saved_item_search MATCH ?
                  AND s.user_id = ?
                  AND (? IS NULL OR s.kind = ?)
                  AND (? IS NULL OR s.status = ?)
                  AND (? IS NULL OR s.collection_id = ?)
                ORDER BY score ASC, s.created_at DESC
                LIMIT 200
            SQL, [
                $match, $userId,
                $filters['kind'] ?? null, $filters['kind'] ?? null,
                $filters['status'] ?? null, $filters['status'] ?? null,
                $filters['collection_id'] ?? null, $filters['collection_id'] ?? null,
            ]);
        } catch (\Throwable $exception) {
            report($exception);

            return [];
        }

        $results = [];
        foreach ($rows as $row) {
            // bm25 returns negative values where more negative is more relevant.
            $results[(int) $row->id] = (float) -$row->score;
        }

        return $results;
    }

    /** @return array<int, float> */
    private function fallback(int $userId, string $query, array $filters): array
    {
        $terms = $this->terms($query);
        if ($terms === []) {
            return [];
        }

        $items = SavedItem::where('user_id', $userId)
            ->when(isset($filters['kind']), fn (Builder $builder) => $builder->where('kind', $filters['kind']))
            ->when(isset($filters['status']), fn (Builder $builder) => $builder->where('status', $filters['status']))
            ->when(isset($filters['collection_id']), fn (Builder $builder) => $builder->where('collection_id', $filters['collection_id']))
            ->where(function (Builder $builder) use ($terms) {
                foreach ($terms as $term) {
                    foreach (['title', 'creator', 'excerpt', 'body_text', 'transcript'] as $field) {
                        $builder->orWhere($field, 'LIKE', '%'.$term.'%');
                    }
                }
            })
            ->latest()
            ->limit(200)
            ->get(['id', 'title', 'creator', 'excerpt', 'body_text', 'transcript']);

        $scores = [];
        foreach ($items as $item) {
            $haystack = mb_strtolower(implode(' ', array_filter([
                $item->title, $item->creator, $item->excerpt, $item->body_text, $item->transcript,
            ])));
            $score = 0.0;
            foreach ($terms as $term) {
                $score += substr_count($haystack, $term);
            }
            $scores[$item->id] = $score;
        }

        arsort($scores);

        return $scores;
    }

    /** Split into safe search words, keeping Unicode letters and numbers. */
    private function terms(string $query): array
    {
        preg_match_all('/[\p{L}\p{N}]+/u', mb_strtolower($query), $matches);

        return array_values(array_unique(array_filter($matches[0] ?? [], fn (string $term) => mb_strlen($term) >= 2)));
    }
}
