<?php

namespace App\Http\Presenters;

use App\Models\Application;
use App\Services\Compliance\NameMatcher;
use App\Services\Compliance\RuleChecks;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/** Builds the "Extracted fields" and "Logbook" tabs of the review workspace. */
class ReviewPresenter
{
    private const LOW_CONFIDENCE = 0.8;

    public static function fields(Application $application): array
    {
        $declared = $application->declared;
        $doc = fn (string $type) => $application->extraction[$type] ?? null;
        $medical = $doc('medical_certificate');
        $logbook = $doc('logbook');
        $identity = $doc('identity_document');

        $rows = [
            self::row('Full name (medical)', $medical, 'holder_name', $declared['full_name'] ?? null, 'name'),
            self::row('Full name (logbook)', $logbook, 'holder_name', $declared['full_name'] ?? null, 'name'),
            self::row('Date of birth', $medical, 'date_of_birth', $declared['date_of_birth'] ?? null, 'date'),
            self::row('Medical class', $medical, 'medical_class', $declared['medical_class'] ?? null, 'class'),
            self::row('Medical valid until', $medical, 'valid_until', 'Valid on '.$application->submitted_at->format('j M Y'), 'expiry', $application->submitted_at),
            self::row('Total flight time', $logbook, 'total_hours', $declared['declared_total_hours'] ?? null, 'hours'),
            self::row('Pilot in command', $logbook, 'pic_hours', $declared['declared_pic_hours'] ?? null, 'hours'),
            self::row('Solo', $logbook, 'solo_hours', $declared['declared_solo_hours'] ?? null, 'hours'),
            self::row('Solo cross-country', $logbook, 'cross_country_hours', $declared['declared_cross_country_hours'] ?? null, 'hours'),
        ];
        if ($identity) {
            $rows[] = self::row('National ID', $identity, 'id_number', $declared['national_id'] ?? null, 'text');
        }

        return array_values(array_filter($rows));
    }

    public static function logbook(Application $application): ?array
    {
        $fields = $application->extraction['logbook']['fields'] ?? null;
        if (! $fields) {
            return null;
        }
        $declared = (float) ($application->declared['declared_total_hours'] ?? 0);
        $total = isset($fields['total_hours']) ? (float) $fields['total_hours'] : null;

        return [
            'pic_hours' => $fields['pic_hours'] ?? null,
            'solo_hours' => $fields['solo_hours'] ?? null,
            'cross_country_hours' => $fields['cross_country_hours'] ?? null,
            'total_hours' => $total,
            'declared_hours' => $declared,
            'minimum_hours' => RuleChecks::MIN_TOTAL_HOURS,
            'mismatch' => $total !== null && abs($total - $declared) > 0.5,
            'below_minimum' => $total !== null && $total < RuleChecks::MIN_TOTAL_HOURS,
            'mode' => $application->extraction['logbook']['mode'] ?? null,
            'hours' => self::hourBars($application, $fields),
        ];
    }

    /**
     * Logbook-extracted vs applicant-declared hours against the KCAA PPL(A) minimums.
     *
     * @param  array<string, mixed>  $fields
     * @return list<array{key:string, label:string, minimum:int, extracted:float|null, declared:float|null}>
     */
    private static function hourBars(Application $application, array $fields): array
    {
        $declared = $application->declared ?? [];
        $num = fn (mixed $v): ?float => is_numeric($v) ? (float) $v : null;

        return [
            ['key' => 'total', 'label' => 'Total hours', 'minimum' => RuleChecks::MIN_TOTAL_HOURS, 'extracted' => $num($fields['total_hours'] ?? null), 'declared' => $num($declared['declared_total_hours'] ?? null)],
            ['key' => 'solo', 'label' => 'Solo hours', 'minimum' => RuleChecks::MIN_SOLO_HOURS, 'extracted' => $num($fields['solo_hours'] ?? null), 'declared' => $num($declared['declared_solo_hours'] ?? null)],
            ['key' => 'cross_country', 'label' => 'Solo cross-country', 'minimum' => RuleChecks::MIN_SOLO_CROSS_COUNTRY_HOURS, 'extracted' => $num($fields['cross_country_hours'] ?? null), 'declared' => $num($declared['declared_cross_country_hours'] ?? null)],
        ];
    }

    private static function row(string $label, ?array $document, string $key, mixed $declared, string $kind, ?CarbonInterface $submitted = null): ?array
    {
        if ($document === null) {
            return null;
        }
        $value = $document['fields'][$key] ?? null;
        $confidence = $document['confidence'] ?? null;
        $parsed = in_array($kind, ['date', 'expiry'], true) ? self::carbon($value) : null;
        $declaredOn = $kind === 'date' ? self::carbon($declared) : null;

        [$status, $note] = match (true) {
            $value === null => ['missing', 'Could not be read'],
            $kind === 'name' && $declared !== null => match (NameMatcher::compare((string) $declared, (string) $value)) {
                NameMatcher::SAME => ['match', null],
                NameMatcher::INITIALS => ['low', 'Uses an initial'],
                default => ['mismatch', 'Does not match the form'],
            },
            $kind === 'date' && $declared !== null => $parsed !== null && $declaredOn !== null && $parsed->isSameDay($declaredOn) ? ['match', null] : ['mismatch', 'Does not match the form'],
            $kind === 'class' && $declared !== null && (int) $declared !== (int) $value => ['mismatch', 'Does not match the form'],
            $kind === 'class' => (int) $value <= 2 ? ['match', null] : ['mismatch', 'PPL needs Class 2'],
            $kind === 'expiry' => $parsed !== null && $submitted !== null && $parsed->gte($submitted->copy()->startOfDay()) ? ['match', null] : ['mismatch', 'Expired before application'],
            $kind === 'hours' && $declared !== null => abs((float) $value - (float) $declared) <= 0.5 ? ['match', null] : ['mismatch', 'Does not match logbook'],
            default => $declared === null || (string) $value === (string) $declared ? ['match', null] : ['mismatch', 'Does not match the form'],
        };

        if ($status === 'match' && $confidence !== null && $confidence < self::LOW_CONFIDENCE) {
            $status = 'low';
            $note = round($confidence * 100).'% confidence';
        }

        return [
            'label' => $label,
            'extracted' => self::format($value, $kind),
            'declared' => self::format($declared, $kind),
            'status' => $status,
            'note' => $note,
            'mode' => $document['mode'] ?? null,
        ];
    }

    private static function format(mixed $value, string $kind): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return match ($kind) {
            'date', 'expiry' => self::carbon($value)?->format('j M Y') ?? (string) $value,
            'hours' => rtrim(rtrim(number_format((float) $value, 1), '0'), '.').' h',
            'class' => 'Class '.$value,
            default => (string) $value,
        };
    }

    /** Unreadable dates from a document must not take down the review page. */
    private static function carbon(mixed $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($value instanceof \DateTimeInterface) {
            return Carbon::instance($value);
        }

        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        return rescue(fn () => Carbon::createFromFormat('Y-m-d', $value), null, false);
    }
}
