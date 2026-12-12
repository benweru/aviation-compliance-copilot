<?php

namespace App\Http\Presenters;

use App\Enums\FindingSeverity;
use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\Finding;
use App\Models\StatusChange;

/**
 * Turns models into the plain arrays the React pages receive as props.
 * Keeping this in one place means pages never see more data than they need.
 */
class ApplicationPresenter
{
    /** A row in the queue / applications table. */
    public static function row(Application $application): array
    {
        $sla = config('avco.sla_days');

        return [
            'id' => $application->id,
            'reference' => $application->reference,
            'applicant' => $application->declaredName(),
            'licence_type' => $application->licence_type->shortLabel(),
            'status' => $application->status->value,
            'status_label' => $application->status->label(),
            'flags' => $application->flags_count ?? 0,
            'days_waiting' => $application->daysWaiting(),
            'sla_days' => $sla,
            'closed' => $application->status->isFinal(),
            'submitted_at' => $application->submitted_at->toIso8601String(),
            'inspector' => $application->inspector ? [
                'name' => $application->inspector->name,
                'initials' => $application->inspector->initials(),
            ] : null,
        ];
    }

    public static function summary(Application $application): array
    {
        return [
            ...self::row($application),
            'licence_type_label' => $application->licence_type->label(),
            'declared' => $application->declared,
            'decision_reason' => $application->decision_reason,
            'decided_at' => $application->decided_at?->toIso8601String(),
            'checked_at' => $application->checked_at?->toIso8601String(),
            'ai_mode' => $application->ai_mode,
        ];
    }

    public static function document(ApplicationDocument $document): array
    {
        return [
            'id' => $document->id,
            'type' => $document->type->value,
            'label' => $document->type->label(),
            'short_label' => $document->type->shortLabel(),
            'mime' => $document->mime,
            'is_image' => $document->isImage(),
            'url' => route('documents.show', [
                'document' => $document,
                'filename' => $document->downloadName(),
            ]),
            'sha256' => $document->sha256,
            'available' => $document->isAvailable(),
        ];
    }

    public static function history(StatusChange $change): array
    {
        return [
            'id' => $change->id,
            'from' => $change->from_status?->label(),
            'to' => $change->to_status->label(),
            'to_status' => $change->to_status->value,
            'actor' => $change->actor->name,
            'reason' => $change->reason,
            'at' => $change->created_at->toIso8601String(),
        ];
    }

    public static function finding(Finding $finding): array
    {
        return [
            'id' => $finding->id,
            'severity' => $finding->severity->value,
            'needs_attention' => $finding->severity->needsAttention(),
            'title' => $finding->title,
            'detail' => $finding->detail,
            'clause_ref' => $finding->clause_ref,
            'clause_quote' => $finding->clause_quote,
            'clause_heading' => $finding->clause?->heading,
            'source' => $finding->source,
            'verified' => $finding->verified,
            'confidence' => $finding->confidence,
        ];
    }

    /** Count of findings that need attention (blocking or major), for the queue's Flags column. */
    public static function flagSeverities(): array
    {
        return [FindingSeverity::Blocking->value, FindingSeverity::Major->value];
    }
}
