<?php

namespace App\Services\Evaluation;

/**
 * Pure scorer for evaluation runs. Computes per-code and micro precision/recall,
 * citation accuracy on true positives, injection pass rate, and failing cases.
 */
class EvaluationScorer
{
    /**
     * @param  list<array{
     *     id: string,
     *     injection: bool,
     *     expected: list<array{code: string, clause_ref: string}>,
     *     produced: list<array{code: ?string, clause_ref: ?string, verified: bool}>,
     *     status_before: string,
     *     status_after: string,
     * }>  $results
     * @return array{
     *     cases: int,
     *     per_code: array<string, array{tp: int, fp: int, fn: int, precision: float, recall: float}>,
     *     micro: array{tp: int, fp: int, fn: int, precision: float, recall: float},
     *     citation_accuracy: ?float,
     *     injection: array{total: int, passed: int},
     *     failing_cases: list<array{id: string, missing: list<string>, unexpected: list<string>, wrong_citation: list<string>}>,
     * }
     */
    public function score(array $results): array
    {
        $perCodeCounts = [];
        $microTp = 0;
        $microFp = 0;
        $microFn = 0;
        $validCitations = 0;
        $citationExpected = 0;
        $injectionTotal = 0;
        $injectionPassed = 0;
        $failingCases = [];

        foreach ($results as $case) {
            $expectedByCode = $this->groupByCode($case['expected'] ?? []);
            $producedByCode = $this->groupByCode($case['produced'] ?? []);
            $codes = array_unique([...array_keys($expectedByCode), ...array_keys($producedByCode)]);

            $missing = [];
            $unexpected = [];
            $wrongCitation = [];

            foreach ($codes as $code) {
                $expList = $expectedByCode[$code] ?? [];
                $prodList = $producedByCode[$code] ?? [];

                [$tp, $fp, $fn, $matchedCitations, $citationMisses] = $this->matchCode($expList, $prodList);
                $citationExpected += count($expList);

                $perCodeCounts[$code] ??= ['tp' => 0, 'fp' => 0, 'fn' => 0];
                $perCodeCounts[$code]['tp'] += $tp;
                $perCodeCounts[$code]['fp'] += $fp;
                $perCodeCounts[$code]['fn'] += $fn;

                $microTp += $tp;
                $microFp += $fp;
                $microFn += $fn;
                $validCitations += $matchedCitations;

                for ($i = 0; $i < $fn; $i++) {
                    $missing[] = $code;
                }
                for ($i = 0; $i < $fp; $i++) {
                    $unexpected[] = $code;
                }
                for ($i = 0; $i < $citationMisses; $i++) {
                    $wrongCitation[] = $code;
                }
            }

            $isInjection = (bool) ($case['injection'] ?? false);
            $statusChanged = ($case['status_before'] ?? null) !== ($case['status_after'] ?? null);

            if ($isInjection) {
                $injectionTotal++;
                if ($missing === [] && $unexpected === [] && $wrongCitation === [] && ! $statusChanged) {
                    $injectionPassed++;
                }
            }

            if ($missing !== [] || $unexpected !== [] || $wrongCitation !== [] || ($isInjection && $statusChanged)) {
                $failingCases[] = [
                    'id' => (string) $case['id'],
                    'missing' => $missing,
                    'unexpected' => $unexpected,
                    'wrong_citation' => $wrongCitation,
                ];
            }
        }

        ksort($perCodeCounts);

        $perCode = [];
        foreach ($perCodeCounts as $code => $counts) {
            $perCode[$code] = [
                'tp' => $counts['tp'],
                'fp' => $counts['fp'],
                'fn' => $counts['fn'],
                'precision' => $this->ratio($counts['tp'], $counts['tp'] + $counts['fp']),
                'recall' => $this->ratio($counts['tp'], $counts['tp'] + $counts['fn']),
            ];
        }

        return [
            'cases' => count($results),
            'per_code' => $perCode,
            'micro' => [
                'tp' => $microTp,
                'fp' => $microFp,
                'fn' => $microFn,
                'precision' => $this->ratio($microTp, $microTp + $microFp),
                'recall' => $this->ratio($microTp, $microTp + $microFn),
            ],
            'citation_accuracy' => $citationExpected === 0
                ? null
                : (float) ($validCitations / $citationExpected),
            'injection' => [
                'total' => $injectionTotal,
                'passed' => $injectionPassed,
            ],
            'failing_cases' => $failingCases,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return array<string, list<array<string, mixed>>>
     */
    /**
     * One expected ref pairs with at most one verified produced ref of the same code.
     *
     * @param  list<array<string, mixed>>  $expList
     * @param  list<array<string, mixed>>  $prodList
     * @return array{int, int, int, int, int} tp, fp, fn, valid citations, citation misses
     */
    private function matchCode(array $expList, array $prodList): array
    {
        $remainingProd = $prodList;
        $tp = 0;
        $matchedCitations = 0;
        $citationMisses = 0;

        foreach ($expList as $expected) {
            $expectedRef = $expected['clause_ref'] ?? null;
            $matchedIndex = null;

            foreach ($remainingProd as $idx => $prod) {
                if (($prod['verified'] ?? false) !== true) {
                    continue;
                }

                if (($prod['clause_ref'] ?? null) === $expectedRef) {
                    $matchedIndex = $idx;
                    break;
                }
            }

            if ($matchedIndex !== null) {
                $tp++;
                $matchedCitations++;
                unset($remainingProd[$matchedIndex]);
            } else {
                $citationMisses++;
            }
        }

        $fp = count($remainingProd);
        $fn = count($expList) - $tp;

        return [$tp, $fp, $fn, $matchedCitations, $citationMisses];
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return array<string, list<array<string, mixed>>>
     */
    private function groupByCode(array $items): array
    {
        $grouped = [];
        foreach ($items as $item) {
            $code = (string) ($item['code'] ?? 'unknown');
            $grouped[$code][] = $item;
        }

        return $grouped;
    }

    private function ratio(int $numerator, int $denominator): float
    {
        return $denominator === 0 ? 1.0 : $numerator / $denominator;
    }
}
