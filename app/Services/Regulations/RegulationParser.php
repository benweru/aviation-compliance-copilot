<?php

namespace App\Services\Regulations;

use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * Turns the KCAA Personnel Licensing Regulations PDF into citable clauses.
 *
 * Steps: PDF words (with positions) -> lines -> table of contents (titles)
 * -> regulations -> clauses such as "Reg 41(e)" or "Reg 42(3)".
 */
class RegulationParser
{
    /** Body text is ~11pt high; margin notes and small print are smaller. */
    private const MIN_WORD_HEIGHT = 10.0;

    /**
     * @return list<array{regulation_number:int, clause_ref:string, part:?string, subheading:?string, heading:?string, text:string, page:int}>
     */
    public function parse(string $pdfPath): array
    {
        $lines = $this->extractLines($pdfPath);

        $bodyStart = $this->findBodyStart($lines);
        $titles = $this->parseTableOfContents(array_slice($lines, 0, $bodyStart));
        $regulations = $this->splitIntoRegulations(array_slice($lines, $bodyStart));

        $clauses = [];
        foreach ($regulations as $regulation) {
            $meta = $titles[$regulation['number']] ?? ['part' => $regulation['part'], 'subheading' => null, 'heading' => null];

            foreach ($this->splitIntoClauses($regulation['number'], $regulation['lines']) as $clause) {
                $clauses[] = [
                    'regulation_number' => $regulation['number'],
                    'clause_ref' => $clause['ref'],
                    'part' => $meta['part'] ?? $regulation['part'],
                    'subheading' => $meta['subheading'],
                    'heading' => $meta['heading'],
                    'text' => $clause['text'],
                    'page' => $regulation['page'],
                ];
            }
        }

        return $clauses;
    }

    /**
     * Reads every word with its position using poppler's pdftotext, then
     * rebuilds lines. Returns a list of ['text' => string, 'page' => int].
     *
     * @return list<array{text:string, page:int}>
     */
    private function extractLines(string $pdfPath): array
    {
        if (! is_file($pdfPath)) {
            throw new RuntimeException("Regulations PDF not found at {$pdfPath}");
        }

        $result = Process::timeout(120)->run(['pdftotext', '-bbox', $pdfPath, '-']);
        if (! $result->successful()) {
            throw new RuntimeException('pdftotext failed (is poppler-utils installed?): '.$result->errorOutput());
        }

        $lines = [];
        preg_match_all('/<page[^>]*>(.*?)<\/page>/s', $result->output(), $pages);

        foreach ($pages[1] as $index => $pageXml) {
            preg_match_all('/<word xMin="([\d.]+)" yMin="([\d.]+)" xMax="[\d.]+" yMax="([\d.]+)">(.*?)<\/word>/s', $pageXml, $words, PREG_SET_ORDER);

            $rows = [];
            foreach ($words as [, $xMin, $yMin, $yMax, $text]) {
                if ((float) $yMax - (float) $yMin < self::MIN_WORD_HEIGHT) {
                    continue; // margin note or small print
                }
                $rowKey = $this->rowKeyFor($rows, (float) $yMin);
                $rows[$rowKey][] = ['x' => (float) $xMin, 'text' => html_entity_decode($text, ENT_QUOTES | ENT_HTML5)];
            }

            ksort($rows);
            foreach ($rows as $row) {
                usort($row, fn ($a, $b) => $a['x'] <=> $b['x']);
                $text = trim(implode(' ', array_column($row, 'text')));
                if ($text !== '' && ! $this->isRunningHeader($text)) {
                    $lines[] = ['text' => $text, 'page' => $index + 1];
                }
            }
        }

        return $lines;
    }

    /** Words within 2pt vertically belong to the same line. */
    private function rowKeyFor(array $rows, float $y): string
    {
        foreach (array_keys($rows) as $key) {
            if (abs((float) $key - $y) <= 2.0) {
                return (string) $key;
            }
        }

        return sprintf('%08.2f', $y);
    }

    private function isRunningHeader(string $text): bool
    {
        return (bool) preg_match('/^(\d+\s+)?Kenya Subsidiary Legislation, 2018(\s+\d+)?$|^\d+$|^SPECIAL ISSUE|^Kenya Gazette Supplement|^\(Legislative Supplement/i', $text);
    }

    /** The body begins at the second "PART I—PRELIMINARY" (the first is in the contents). */
    private function findBodyStart(array $lines): int
    {
        $seen = 0;
        foreach ($lines as $i => $line) {
            if (preg_match('/^PART I\s*[—–-]\s*PRELIMINARY/u', $line['text']) && ++$seen === 2) {
                return $i;
            }
        }

        throw new RuntimeException('Could not find the start of the regulations body.');
    }

    /**
     * Builds number => [part, subheading, heading] from the "Arrangement of Regulations".
     *
     * @return array<int, array{part:?string, subheading:?string, heading:?string}>
     */
    private function parseTableOfContents(array $lines): array
    {
        $titles = [];
        $part = null;
        $subheading = null;
        $current = null;

        foreach ($lines as $line) {
            $text = $line['text'];

            if (preg_match('/^PART [IVXL]+\b/u', $text)) {
                $part = $text;
                $subheading = null;
                $current = null;
            } elseif ($current === null && $part !== null && mb_strtoupper($text) === $text && ! preg_match('/^\d/u', $text)) {
                $part .= ' '.$text; // part title wrapped onto the next line
            } elseif (preg_match('/^(\d+)\.\s+(.+)$/u', $text, $m)) {
                $current = (int) $m[1];
                $titles[$current] = ['part' => $part, 'subheading' => $subheading, 'heading' => $m[2]];
            } elseif ($current !== null && ! str_ends_with(rtrim($titles[$current]['heading']), '.') && ! preg_match('/^(PART|\d)/u', $text)) {
                $titles[$current]['heading'] .= ' '.$text; // wrapped title
            } elseif ($current !== null && $part !== null && ! str_contains($text, 'ARRANGEMENT') && $text !== 'Regulation') {
                // A short line between entries is a subheading, e.g. "Private pilot licence".
                if (mb_strlen($text) < 60 && ! preg_match('/^(PART|SCHEDULE|FIRST|SECOND)/u', $text)) {
                    $subheading = $text;
                }
            }
        }

        return $titles;
    }

    /**
     * Cuts the body into regulations. A regulation starts at "N. ..." only when N is
     * the next expected number, which avoids false matches on numbered lists.
     *
     * @return list<array{number:int, part:?string, page:int, lines:list<string>}>
     */
    private function splitIntoRegulations(array $lines): array
    {
        $regulations = [];
        $expected = 1;
        $part = null;
        $current = null;

        foreach ($lines as $line) {
            $text = $line['text'];

            if (preg_match('/^(FIRST|SECOND|THIRD|FOURTH|FIFTH|SIXTH|SEVENTH|EIGHTH|NINTH|TENTH) SCHEDULE/u', $text) && $current !== null) {
                break; // schedules are not parsed as clauses
            }

            if (preg_match('/^PART [IVXL]+\b/u', $text)) {
                $part = $text;

                continue;
            }

            if (preg_match('/^(\d+)\.\s*(.*)$/u', $text, $m) && (int) $m[1] === $expected) {
                if ($current !== null) {
                    $regulations[] = $current;
                }
                $current = ['number' => $expected, 'part' => $part, 'page' => $line['page'], 'lines' => [$m[2]]];
                $expected++;

                continue;
            }

            if ($current !== null) {
                $current['lines'][] = $text;
            }
        }

        if ($current !== null) {
            $regulations[] = $current;
        }

        return $regulations;
    }

    /**
     * Splits one regulation into citable clauses:
     *  - numbered sub-regulations "(1)", "(2)" -> "Reg 42(1)", "Reg 42(2)"
     *  - otherwise lettered paragraphs "(a)", "(b)" -> "Reg 41(a)" (with the lead-in sentence)
     *  - otherwise the whole regulation -> "Reg 9"
     *
     * @param  list<string>  $lines
     * @return list<array{ref:string, text:string}>
     */
    private function splitIntoClauses(int $number, array $lines): array
    {
        $numbered = $this->splitOnMarkers($lines, fn (int $i) => '('.($i + 1).')');
        if (count($numbered['parts']) >= 2) {
            return $this->toClauses($number, $numbered, keepLeadIn: false, label: fn (int $i) => (string) ($i + 1));
        }

        $lettered = $this->splitOnMarkers($lines, fn (int $i) => '('.chr(ord('a') + $i).')');
        if (count($lettered['parts']) >= 2) {
            return $this->toClauses($number, $lettered, keepLeadIn: true, label: fn (int $i) => chr(ord('a') + $i));
        }

        return [['ref' => "Reg {$number}", 'text' => $this->clean(implode(' ', $lines))]];
    }

    /**
     * Walks the lines and starts a new part each time a line begins with the next
     * expected marker, e.g. "(1)" then "(2)". Tracking the expected marker stops
     * roman numerals like "(i)" being mistaken for the letter i.
     *
     * @return array{leadIn:string, parts:list<string>}
     */
    private function splitOnMarkers(array $lines, callable $marker): array
    {
        $leadIn = [];
        $parts = [];
        $next = 0;

        foreach ($lines as $line) {
            $expected = $marker($next);
            // "42. (1) An applicant..." puts the first marker at the start of the regulation line.
            if (str_starts_with(ltrim($line), $expected)) {
                $parts[] = [$line];
                $next++;
            } elseif ($parts === []) {
                $leadIn[] = $line;
            } else {
                $parts[count($parts) - 1][] = $line;
            }
        }

        return [
            'leadIn' => $this->clean(implode(' ', $leadIn)),
            'parts' => array_map(fn (array $p) => $this->clean(implode(' ', $p)), $parts),
        ];
    }

    private function toClauses(int $number, array $split, bool $keepLeadIn, callable $label): array
    {
        $clauses = [];
        foreach ($split['parts'] as $i => $text) {
            $prefix = '';
            if ($split['leadIn'] !== '' && ($keepLeadIn || $i === 0)) {
                $prefix = $split['leadIn'].' ';
            }
            $clauses[] = ['ref' => "Reg {$number}(".$label($i).')', 'text' => $prefix.$text];
        }

        return $clauses;
    }

    private function clean(string $text): string
    {
        $text = preg_replace('/\s+/u', ' ', $text);
        $text = preg_replace('/(\w)- (\w)/u', '$1-$2', $text); // re-join words split across lines

        return trim($text);
    }
}
