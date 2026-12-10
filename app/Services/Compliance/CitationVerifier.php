<?php

namespace App\Services\Compliance;

use App\Models\Clause;
use App\Services\Regulations\ClauseSearch;

/**
 * Checks a citation in code, so the AI can never invent a regulation.
 *  - clause_ref must exist in the clauses table, otherwise the finding is dropped;
 *  - the quote must really appear in that clause, otherwise it is kept but marked
 *    "not verified" and the real clause text is shown instead.
 */
class CitationVerifier
{
    private const MIN_MATCH_LENGTH = 30;

    public function __construct(private ClauseSearch $search) {}

    /**
     * @param  array{clause_ref?:string, quote?:?string}  $citation
     * @return array{clause:Clause, clause_ref:string, clause_quote:string, verified:bool}|null null = reject
     */
    public function verify(array $citation, ?array $allowedRefs = null): ?array
    {
        $ref = ClauseSearch::normaliseRef((string) ($citation['clause_ref'] ?? ''));

        // When the model was given a list of clauses, it may only cite from that list.
        if ($allowedRefs !== null && ! in_array($ref, $allowedRefs, true)) {
            return null;
        }

        $clause = $this->search->findByRef($ref);
        if (! $clause) {
            return null;
        }

        $quote = trim((string) ($citation['quote'] ?? ''));
        $verified = $quote !== '' && $this->quoteAppearsIn($quote, $clause->text);

        return [
            'clause' => $clause,
            'clause_ref' => $clause->clause_ref,
            'clause_quote' => $verified ? $quote : $clause->excerpt(),
            'verified' => $verified,
        ];
    }

    private function quoteAppearsIn(string $quote, string $text): bool
    {
        $quote = $this->normalise($quote);
        $text = $this->normalise($text);

        if (mb_strlen($quote) < self::MIN_MATCH_LENGTH) {
            return false; // too short to prove anything
        }

        if (str_contains($text, $quote)) {
            return true;
        }

        // Allow small differences (punctuation, a dropped word) against the best window.
        $window = mb_strlen($quote);
        $step = max(1, intdiv($window, 4));
        for ($start = 0; $start + $window <= mb_strlen($text) + $step; $start += $step) {
            similar_text($quote, mb_substr($text, $start, $window), $percent);
            if ($percent >= 90) {
                return true;
            }
        }

        return false;
    }

    private function normalise(string $value): string
    {
        $value = mb_strtolower($value);
        $value = str_replace(['’', '‘', '“', '”', '—', '–'], ["'", "'", '"', '"', '-', '-'], $value);

        return trim(preg_replace('/\s+/u', ' ', $value));
    }
}
