<?php

namespace App\Services\Compliance;

/** Compares two personal names, tolerating case, punctuation and middle initials. */
class NameMatcher
{
    public const SAME = 'same';

    public const INITIALS = 'initials';   // e.g. "Peter K. Ndegwa" vs "Peter Kamau Ndegwa"

    public const DIFFERENT = 'different';

    public static function compare(string $a, string $b): string
    {
        $x = self::parts($a);
        $y = self::parts($b);

        if ($x === $y) {
            return self::SAME;
        }

        // Same number of names, each either equal or an initial of the other.
        if (count($x) === count($y)) {
            foreach ($x as $i => $part) {
                $other = $y[$i];
                $isInitial = (mb_strlen($part) === 1 && str_starts_with($other, $part))
                    || (mb_strlen($other) === 1 && str_starts_with($part, $other));
                if ($part !== $other && ! $isInitial) {
                    return self::DIFFERENT;
                }
            }

            return self::INITIALS;
        }

        return self::DIFFERENT;
    }

    /** @return list<string> */
    private static function parts(string $name): array
    {
        $clean = mb_strtolower(preg_replace('/[^\pL\s]/u', ' ', $name));

        return preg_split('/\s+/u', trim($clean), -1, PREG_SPLIT_NO_EMPTY);
    }
}
