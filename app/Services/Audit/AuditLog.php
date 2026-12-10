<?php

namespace App\Services\Audit;

use App\Models\AuditEvent;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Writes and verifies the hash-chained audit trail. */
class AuditLog
{
    public const LOCK_KEY = 71001;

    /** @param  array<string, mixed>  $payload */
    public function record(string $action, ?User $actor, Model $subject, array $payload): AuditEvent
    {
        return DB::transaction(function () use ($action, $actor, $subject, $payload): AuditEvent {
            DB::select('select pg_advisory_xact_lock(?)', [self::LOCK_KEY]);

            $last = AuditEvent::query()->orderByDesc('sequence')->first();
            $sequence = $last ? $last->sequence + 1 : 1;
            $prevHash = $last ? $last->hash : str_repeat('0', 64);

            // Format in UTC with microsecond precision so hash input matches what Postgres stores.
            $occurredAt = now()->utc();
            $occurredAtIso = $occurredAt->format('Y-m-d\TH:i:s.u\Z');

            $actorId = (string) ($actor?->id ?? '');
            $subjectType = $subject->getMorphClass();
            $subjectId = (string) $subject->getKey();

            $normalizedPayload = $this->normalizePayload($payload);
            $payloadJson = $this->canonicalJson($normalizedPayload);

            $hash = $this->digest(
                $prevHash,
                $sequence,
                $occurredAtIso,
                $actorId,
                $action,
                $subjectType,
                $subjectId,
                $payloadJson,
            );

            return AuditEvent::create([
                'sequence' => $sequence,
                'occurred_at' => $occurredAt,
                'actor_id' => $actor?->id,
                'action' => $action,
                'subject_type' => $subjectType,
                'subject_id' => $subject->getKey(),
                'payload' => $normalizedPayload,
                'prev_hash' => $prevHash,
                'hash' => $hash,
            ]);
        });
    }

    /** Returns null when the chain is intact (or empty), or the first broken sequence number. */
    public function verify(): ?int
    {
        $expectedSequence = 1;
        $expectedPrevHash = str_repeat('0', 64);

        foreach (AuditEvent::query()->orderBy('sequence')->cursor() as $event) {
            if ($event->sequence !== $expectedSequence) {
                return $expectedSequence;
            }

            if (! hash_equals($expectedPrevHash, $event->prev_hash)) {
                return $event->sequence;
            }

            $expectedHash = $this->digest(
                $event->prev_hash,
                $event->sequence,
                $event->occurred_at->copy()->utc()->format('Y-m-d\TH:i:s.u\Z'),
                (string) ($event->actor_id ?? ''),
                $event->action,
                $event->subject_type,
                (string) $event->subject_id,
                $this->canonicalJson($this->payloadFromRow($event)),
            );

            if (! hash_equals($expectedHash, $event->hash)) {
                return $event->sequence;
            }

            $expectedPrevHash = $event->hash;
            $expectedSequence++;
        }

        return null;
    }

    /**
     * jsonb does not preserve key order or float formatting; keep payload scalars strictly int or string.
     *
     * @param  array<mixed>  $payload
     * @return array<mixed>
     */
    /**
     * @param  array<mixed>  $payload
     * @return array<mixed>
     */
    private function normalizePayload(array $payload): array
    {
        $normalized = [];

        foreach ($payload as $key => $value) {
            $normalized[$key] = $this->normalizeValue($value);
        }

        return $normalized;
    }

    private function normalizeValue(mixed $value): mixed
    {
        if ($value instanceof \stdClass) {
            return $this->normalizeObject($value);
        }

        if (is_array($value)) {
            if (array_is_list($value)) {
                return array_map(fn (mixed $item) => $this->normalizeValue($item), $value);
            }

            return $this->normalizePayload($value);
        }

        if (is_int($value) || is_string($value)) {
            return $value;
        }

        return (string) ($value ?? '');
    }

    /**
     * @return array<mixed>|\stdClass
     */
    private function normalizeObject(\stdClass $value): array|\stdClass
    {
        $normalized = $this->normalizePayload((array) $value);

        return $normalized === [] ? (object) [] : $normalized;
    }

    private function payloadFromRow(AuditEvent $event): mixed
    {
        $raw = $event->getRawOriginal('payload');

        return json_decode(
            is_string($raw) ? $raw : json_encode($raw, JSON_THROW_ON_ERROR),
            false,
            512,
            JSON_THROW_ON_ERROR,
        );
    }

    private function canonicalJson(mixed $payload): string
    {
        $encoded = json_encode(
            $this->encodeForJson($payload),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        );

        return $encoded;
    }

    private function encodeForJson(mixed $value): mixed
    {
        if ($value instanceof \stdClass) {
            $properties = get_object_vars($value);
            ksort($properties, SORT_STRING);
            $object = new \stdClass;
            foreach ($properties as $key => $item) {
                $object->{$key} = $this->encodeForJson($item);
            }

            return $object;
        }

        if (is_array($value)) {
            if (array_is_list($value)) {
                return array_map(fn (mixed $item) => $this->encodeForJson($item), $value);
            }

            ksort($value, SORT_STRING);
            $encoded = [];
            foreach ($value as $key => $item) {
                $encoded[$key] = $this->encodeForJson($item);
            }

            return $encoded;
        }

        return $value;
    }

    private function digest(
        string $prev,
        int $sequence,
        string $occurredAt,
        string $actorId,
        string $action,
        string $subjectType,
        string $subjectId,
        string $payloadJson,
    ): string {
        return hash('sha256', $this->prefixedDigest([
            $prev,
            (string) $sequence,
            $occurredAt,
            $actorId,
            $action,
            $subjectType,
            $subjectId,
            $payloadJson,
        ]));
    }

    /** @param  list<string>  $parts */
    private function prefixedDigest(array $parts): string
    {
        return implode('', array_map(
            fn (string $part) => strlen($part).':'.$part,
            $parts,
        ));
    }
}
