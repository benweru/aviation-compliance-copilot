<?php

namespace App\Services\Compliance;

use App\Enums\FindingSeverity;
use App\Models\Application;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Deterministic checks that need no AI. Each one is tied to the regulation clause
 * it enforces (the clause_ref must exist in the clauses table: see ComplianceCheck).
 * Because these never depend on a model, the demo works fully offline.
 */
class RuleChecks
{
    // Reg 44(1)(a): PPL(A) single-engine minimums.
    public const MIN_TOTAL_HOURS = 40;

    public const MIN_SOLO_HOURS = 10;

    public const MIN_SOLO_CROSS_COUNTRY_HOURS = 5;

    // Reg 41(a): minimum age for an aeroplane PPL.
    public const MIN_AGE = 17;

    /**
     * @return list<array{rule_code:string, severity:FindingSeverity, title:string, detail:string, clause_ref:string}>
     */
    public function run(Application $application): array
    {
        $declared = $application->declared;
        $medical = $application->extraction['medical_certificate']['fields'] ?? [];
        $logbook = $application->extraction['logbook']['fields'] ?? [];
        $identity = $application->extraction['identity_document']['fields'] ?? [];
        $submitted = $application->submitted_at;

        return array_values(array_filter([
            $this->medicalExpired($medical, $submitted),
            $this->medicalClass($medical, $declared),
            $this->minimumAge($declared, $submitted),
            ...$this->minimumHours($logbook, $declared),
            $this->hoursMismatch($logbook, $declared),
            $this->nameMismatch($declared, $medical, $logbook, $identity),
            $this->dateOfBirthMismatch($declared, $medical, $identity),
        ]));
    }

    private function medicalExpired(array $medical, CarbonInterface $submitted): ?array
    {
        $validUntil = $this->date($medical['valid_until'] ?? null);
        if (! $validUntil || $validUntil->gte($submitted->copy()->startOfDay())) {
            return null;
        }

        return $this->finding('medical.expired', FindingSeverity::Blocking,
            'Medical certificate expired before the application',
            "Valid until {$validUntil->format('j M Y')}. Application received {$submitted->format('j M Y')}.",
            'Reg 41(e)');
    }

    private function medicalClass(array $medical, array $declared): ?array
    {
        $class = $medical['medical_class'] ?? $declared['medical_class'] ?? null;
        if ($class === null || (int) $class <= 2) {
            return null;
        }

        return $this->finding('medical.class', FindingSeverity::Blocking,
            "Class {$class} medical is not enough for a PPL",
            'A Private Pilot Licence needs a valid Class 2 medical certificate (or Class 1).',
            'Reg 41(e)');
    }

    private function minimumAge(array $declared, CarbonInterface $submitted): ?array
    {
        $dob = $this->date($declared['date_of_birth'] ?? null);
        if (! $dob) {
            return null;
        }
        $age = (int) $dob->diffInYears($submitted);
        if ($age >= self::MIN_AGE) {
            return null;
        }

        return $this->finding('age.minimum', FindingSeverity::Blocking,
            'Applicant is under the minimum age',
            "Aged {$age} on the application date. A PPL(A) applicant must be at least ".self::MIN_AGE.'.',
            'Reg 41(a)');
    }

    /** Uses logbook totals when we have them, otherwise the declared numbers. */
    private function minimumHours(array $logbook, array $declared): array
    {
        $total = $logbook['total_hours'] ?? $declared['declared_total_hours'] ?? null;
        $solo = $logbook['solo_hours'] ?? $declared['declared_solo_hours'] ?? null;
        $crossCountry = $logbook['cross_country_hours'] ?? $declared['declared_cross_country_hours'] ?? null;
        $basis = isset($logbook['total_hours']) ? 'in the logbook' : 'declared';

        $findings = [];
        if ($total !== null && (float) $total < self::MIN_TOTAL_HOURS) {
            $findings[] = $this->finding('hours.minimum', FindingSeverity::Blocking,
                'Total flight time is below the PPL minimum',
                $this->hours($total)." {$basis}. PPL(A) needs at least ".self::MIN_TOTAL_HOURS.' h.',
                'Reg 44(1)');
        }
        if ($solo !== null && (float) $solo < self::MIN_SOLO_HOURS) {
            $findings[] = $this->finding('hours.solo', FindingSeverity::Blocking,
                'Solo flight time is below the PPL minimum',
                $this->hours($solo)." solo {$basis}. PPL(A) needs at least ".self::MIN_SOLO_HOURS.' h solo.',
                'Reg 44(1)');
        }
        if ($crossCountry !== null && (float) $crossCountry < self::MIN_SOLO_CROSS_COUNTRY_HOURS) {
            $findings[] = $this->finding('hours.cross_country', FindingSeverity::Blocking,
                'Solo cross-country time is below the PPL minimum',
                $this->hours($crossCountry)." {$basis}. PPL(A) needs at least ".self::MIN_SOLO_CROSS_COUNTRY_HOURS.' h solo cross-country.',
                'Reg 44(1)');
        }

        return $findings;
    }

    private function hoursMismatch(array $logbook, array $declared): ?array
    {
        $logged = $logbook['total_hours'] ?? null;
        $claimed = $declared['declared_total_hours'] ?? null;
        if ($logged === null || $claimed === null || abs((float) $logged - (float) $claimed) <= 0.5) {
            return null;
        }

        return $this->finding('hours.mismatch', FindingSeverity::Major,
            'Declared flight hours do not match the logbook',
            $this->hours($claimed).' declared, '.$this->hours($logged).' in the logbook.',
            'Reg 31(1)');
    }

    private function nameMismatch(array $declared, array $medical, array $logbook, array $identity): ?array
    {
        $name = $declared['full_name'] ?? null;
        $others = array_filter([
            'medical certificate' => $medical['holder_name'] ?? null,
            'logbook' => $logbook['holder_name'] ?? null,
            'ID' => $identity['full_name'] ?? null,
        ]);
        if (! $name) {
            return null;
        }

        foreach ($others as $where => $other) {
            $match = NameMatcher::compare($name, $other);
            if ($match === NameMatcher::DIFFERENT) {
                return $this->finding('name.mismatch', FindingSeverity::Major,
                    "Name on the {$where} does not match the application",
                    "\"{$other}\" on the {$where}, \"{$name}\" on the form.",
                    'Reg 199(2)');
            }
            if ($match === NameMatcher::INITIALS) {
                return $this->finding('name.initial', FindingSeverity::Minor,
                    "Name on the {$where} uses a middle initial",
                    "\"{$other}\" vs \"{$name}\". Likely clerical. Does not block the application.",
                    'Reg 199(2)');
            }
        }

        return null;
    }

    private function dateOfBirthMismatch(array $declared, array $medical, array $identity): ?array
    {
        $dob = $this->date($declared['date_of_birth'] ?? null);
        foreach (['medical certificate' => $medical, 'ID' => $identity] as $where => $fields) {
            $other = $this->date($fields['date_of_birth'] ?? null);
            if ($dob && $other && ! $dob->isSameDay($other)) {
                return $this->finding('dob.mismatch', FindingSeverity::Major,
                    "Date of birth on the {$where} does not match",
                    "{$other->format('j M Y')} on the {$where}, {$dob->format('j M Y')} on the form.",
                    'Reg 41(a)');
            }
        }

        return null;
    }

    private function finding(string $code, FindingSeverity $severity, string $title, string $detail, string $clauseRef): array
    {
        return ['rule_code' => $code, 'severity' => $severity, 'title' => $title, 'detail' => $detail, 'clause_ref' => $clauseRef];
    }

    private function date(mixed $value): ?Carbon
    {
        try {
            return $value ? Carbon::parse($value) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private function hours(mixed $value): string
    {
        return rtrim(rtrim(number_format((float) $value, 1), '0'), '.').' h';
    }
}
