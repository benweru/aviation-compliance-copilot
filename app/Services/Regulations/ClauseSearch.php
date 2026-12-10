<?php

namespace App\Services\Regulations;

use App\Models\Clause;
use App\Services\LlmGateway;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Pgvector\Laravel\Vector;
use Throwable;

/**
 * Hybrid search over regulation clauses:
 *  - keyword search with Postgres full-text (always available),
 *  - meaning-based search with pgvector embeddings (when AI is online),
 * merged with Reciprocal Rank Fusion so neither list dominates.
 */
class ClauseSearch
{
    private const RRF_K = 60;

    public function __construct(private LlmGateway $gateway) {}

    /** @return Collection<int, Clause> */
    public function search(string $query, int $limit = 8): Collection
    {
        $query = trim($query);
        if ($query === '') {
            return collect();
        }

        $keywordIds = $this->keywordSearch($query, $limit * 3);
        $vectorIds = $this->vectorSearch($query, $limit * 3);

        $scores = [];
        foreach ([$keywordIds, $vectorIds] as $rankedIds) {
            foreach ($rankedIds as $rank => $id) {
                $scores[$id] = ($scores[$id] ?? 0) + 1 / (self::RRF_K + $rank + 1);
            }
        }
        arsort($scores);
        $ids = array_slice(array_keys($scores), 0, $limit);

        $clauses = Clause::whereIn('id', $ids)->get()->keyBy('id');

        return collect($ids)->map(fn ($id) => $clauses[$id])->values();
    }

    /** Exact lookup used to verify citations, e.g. "Reg 41(e)". */
    public function findByRef(string $clauseRef): ?Clause
    {
        return Clause::where('clause_ref', self::normaliseRef($clauseRef))->first();
    }

    /** "Regulation 41 (e)" / "reg. 41(e)" / "r41(e)" -> "Reg 41(e)". */
    public static function normaliseRef(string $ref): string
    {
        $ref = trim($ref);
        if (preg_match('/^(?:reg(?:ulation)?\.?|r\.?)?\s*(\d+)\s*((?:\(\s*[a-z0-9]+\s*\))*)/i', $ref, $m)) {
            $suffix = strtolower(preg_replace('/\s+/', '', $m[2]));

            return 'Reg '.$m[1].$suffix;
        }

        return $ref;
    }

    /** @return list<int> */
    private function keywordSearch(string $query, int $limit): array
    {
        // Try strict matching first ("all words"), then loosen to "any word".
        $ids = Clause::query()
            ->whereRaw("search_vector @@ websearch_to_tsquery('english', ?)", [$query])
            ->orderByRaw("ts_rank_cd(search_vector, websearch_to_tsquery('english', ?)) DESC", [$query])
            ->limit($limit)
            ->pluck('id')
            ->all();

        if ($ids !== []) {
            return $ids;
        }

        $anyWords = implode(' or ', preg_split('/\s+/', preg_replace('/[^\pL\pN\s]/u', ' ', $query), -1, PREG_SPLIT_NO_EMPTY));

        return Clause::query()
            ->whereRaw("search_vector @@ websearch_to_tsquery('english', ?)", [$anyWords])
            ->orderByRaw("ts_rank_cd(search_vector, websearch_to_tsquery('english', ?)) DESC", [$anyWords])
            ->limit($limit)
            ->pluck('id')
            ->all();
    }

    /** @return list<int> */
    private function vectorSearch(string $query, int $limit): array
    {
        if (! $this->gateway->isOnline() || ! Clause::whereNotNull('embedding')->exists()) {
            return [];
        }

        try {
            $vector = $this->gateway->embed([$query])[0] ?? null;
            if ($vector === null) {
                return [];
            }

            return Clause::query()
                ->whereNotNull('embedding')
                ->orderByRaw('embedding <=> ?', [new Vector($vector)])
                ->limit($limit)
                ->pluck('id')
                ->all();
        } catch (Throwable $e) {
            Log::warning('AvCo vector search failed', ['error' => $e->getMessage()]);

            return [];
        }
    }
}
