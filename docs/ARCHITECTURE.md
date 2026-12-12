# AvCo architecture

AvCo (Aviation Compliance Co-pilot) is a Laravel 13 + Inertia v3 + React 19 demo for civil aviation licensing review. Applicants submit synthetic PPL(A) files; inspectors claim work from a queue, read cited compliance findings, and record decisions. All status changes flow through `ApplicationWorkflow`; permissions live in `ApplicationPolicy`.

## Data structures and core algorithms

### Hash-chained audit trail

`AuditLog` appends rows to `audit_events` inside a transaction guarded by a Postgres advisory lock (`LOCK_KEY = 71001`). Each event stores sequence, UTC `occurred_at` (microsecond precision), actor, action, subject morph, canonical JSON payload, `prev_hash`, and SHA-256 `hash`. The digest uses length-prefixed fields so tampering breaks the chain.

`AuditLog::verify()` walks events in sequence order — **O(n)** over the table — checking sequence continuity, `prev_hash` linkage, and recomputed hashes. It returns `null` when intact, or the first broken sequence number. DB triggers on `audit_events` reject UPDATE, DELETE, and TRUNCATE (Postgres only in production; tests use the same schema on PostgreSQL).

### Hybrid regulation retrieval

`ClauseSearch` runs Postgres GIN full-text search on a generated `search_vector` column and, when `LlmGateway` is online, pgvector HNSW cosine search on 768-dimensional embeddings. Result lists are merged with **Reciprocal Rank Fusion** (`RRF_K = 60`). If embeddings are unavailable, keyword search still returns results (graceful fallback used in CI with `AVCO_AI_OFFLINE=true`).

### Compliance checking

`ComplianceCheck` combines a **deterministic rule engine** (age, medical class/validity, hours, identity consistency) with optional LLM observations. `CitationVerifier` checks AI quotes against ingested clause text before findings are stored. Unsupported citations are handled per current verifier rules (see trade-offs in [`DEEP_REVIEW.md`](DEEP_REVIEW.md)).

## Application lifecycle (FSM)

Statuses are defined in `ApplicationStatus`. Only `ApplicationWorkflow` may transition an `Application` row (with `lockForUpdate` on contested paths).

| From             | Allowed to                                            |
| ---------------- | ----------------------------------------------------- |
| `submitted`      | `under_review`, `withdrawn`                           |
| `under_review`   | `approved`, `rejected`, `info_requested`, `withdrawn` |
| `info_requested` | `submitted`, `withdrawn`                              |
| `approved`       | _(final)_                                             |
| `rejected`       | _(final)_                                             |
| `withdrawn`      | _(final)_                                             |

```mermaid
stateDiagram-v2
    [*] --> submitted
    submitted --> under_review : inspector claims
    submitted --> withdrawn : applicant withdraws
    under_review --> approved : decide
    under_review --> rejected : decide
    under_review --> info_requested : decide
    under_review --> withdrawn : applicant withdraws
    info_requested --> submitted : applicant resubmits
    info_requested --> withdrawn : applicant withdraws
    approved --> [*]
    rejected --> [*]
    withdrawn --> [*]
```

**Optimistic concurrency on compliance checks:** resubmit increments `check_revision` and clears `last_check_run_id`. `ComplianceCheck` re-reads the locked row before publishing findings so stale jobs cannot overwrite a newer submission.

## Persistence and indexing

- **Applications:** indexed by `status`, `submitted_at`, and foreign keys for applicant/inspector.
- **Clauses:** `regulation_number`, unique `(source, clause_ref)`, GIN on `search_vector`, HNSW on `embedding`.
- **Audit filters (2026-12-11):** composite indexes on `(action, sequence)`, `(actor_id, sequence)`, and `occurred_at` to support paginated inspector audit views.

Regulation browse supports `part` filters and regulation-number jump (`regulation_number` / `clause_ref` prefix) without changing hybrid search behaviour.

## Security and access control

| Concern       | Implementation                                                                                |
| ------------- | --------------------------------------------------------------------------------------------- |
| RBAC          | `ApplicationPolicy` + `Gate::authorize` in controllers; applicants scoped to own applications |
| Audit access  | `viewAudit` gate (`User::isInspector()`, includes admin)                                      |
| Abuse         | Route throttling (e.g. submit/withdraw `10,1`, claim `30,1`)                                  |
| Documents     | Stored under random paths; streamed with MIME inspection                                      |
| Data boundary | Synthetic demo data only; no production PII                                                   |
| Auth extras   | Fortify email verification, 2FA, passkeys; Google/GitHub OAuth (optional env credentials)     |
| OAuth linking | Verified provider email may attach to an existing local user; new emails become applicants    |

`SecurityHeaders` middleware sets baseline browser protections on every web response. `LlmGateway` exposes an offline mode (`config('avco.llm.offline')` / `AVCO_AI_OFFLINE`) so CI and demos run without live Gemini credentials while still exercising rule-only checks.

## Engineering and delivery

- **CI** (`.github/workflows/ci.yml`): PHPUnit on PostgreSQL with pgvector; frontend `lint`, `tsc`, and Vite build (Wayfinder needs `php artisan`); Docker image build smoke test.
- **PR workflow:** template in `.github/pull_request_template.md`; review notes in `docs/CODE_REVIEW.md`.
- **Stack:** PHP 8.4, React 19, TypeScript, shadcn/ui, Tailwind v4, light theme only.
- **Ops:** FrankenPHP Docker image; Render deploy path documented in `docs/DEPLOY.md`.

## Honest trade-offs

AvCo optimises for interview clarity over production completeness. Notable gaps documented in [`DEEP_REVIEW.md`](DEEP_REVIEW.md) include: audit payloads that do not hash full decision text, no external anchor for the audit head, resubmit without document replacement, citation fuzzy-matching behaviour, and sync-queue timing on small hosts. These are acceptable for a demo but would need hardening before a live regulator deployment.

## Web application shape

There is no separate JSON API: Inertia controllers (`ApplicationController`, `QueueController`, `ReviewController`, `RegulationController`, `AuditController`) render React pages under `resources/js/pages/`. Shared props (`auth`, `ai`, `flash`) are merged in `HandleInertiaRequests`. Wayfinder generates typed route helpers for forms.

**Applicant journey:** create application → `ApplicationWorkflow::submit` → synchronous or queued `RunComplianceCheck` → track status on `applications/show` (resubmit when `info_requested`, withdraw while non-final).

**Inspector journey:** `queue/index` shows claimable `submitted` rows (`waiting` count excludes withdrawn and assigned cases) → `claim` / `claimNext` → `review/show` with findings, field comparison, and decision POST.

## Evaluation harness

`php artisan avco:eval` runs a fixed **36-case** evaluation set through `EvaluationRunner`, reporting precision, recall, and citation accuracy per rule plus offline prompt-injection checks. Eval uses the application database; it is intended for CI and offline measurement, not concurrent demo traffic.

## User profile and notifications

`users` stores optional `phone`, `organization`, and `licence_reference`, plus `timezone` (default `Africa/Nairobi`) and `email_notifications`. Updates go through `ProfileUpdateRequest` / `ProfileValidationRules` and are exposed on the shared `auth.user` Inertia prop for `settings/profile.tsx`. Role is read-only in the UI (`Role::label()`).

## Withdrawals and queue semantics

`ApplicationWorkflow::withdraw` clears `inspector_id` and `claimed_at`, writes `application.withdrawn` to the audit chain, and records a `StatusChange` with optional reason. Withdrawn files are final (`isFinal()`), disappear from claim-next selection, and are excluded from the queue’s active `all` count aggregate (withdrawn still has its own status tab).

## Audit UI

`AuditController` paginates **25** events per page with filters: `reference` (JSON payload), exact `action`, `actor_id`, and inclusive `from`/`to` dates (Africa/Nairobi days) on `occurred_at`. Filter option lists (`distinct` actions, actors with events) keep the inspector UI fast as the chain grows. Chain verification still runs on the full table via `AuditLog::verify()`, independent of the current page.

## Regulation browser

Browse mode paginates clauses (25 per page) ordered by `regulation_number`. Search mode (`q`) delegates to `ClauseSearch` (20 results, no pagination). The README cites **748 clauses across 212 regulations** after KCAA PDF ingest. Part filters and jump-to-regulation navigation preserve query strings like other list pages.

## Testing and quality gates

The repo targets **129** PHPUnit tests on PostgreSQL (see README badge); feature tests cover workflow locks, audit integrity, compliance citations, evaluation scoring, and the new withdrawal, audit filter, regulation browse, and profile field behaviour. Frontend CI runs ESLint, Prettier, and `tsc` against the Vite bundle.

## Upload persistence and back-button hygiene

`application_document_blobs` stores upload bytes as base64 so demos survive ephemeral disk on Render Free; reads prefer the blob, fall back to the local file, and `absolutePath()` rehydrates disk for extractors. `PreventBackHistory` sends `Cache-Control: no-store` on authenticated routes so logout cannot revive cached pages from the back stack.

## Related reading

- [`README.md`](../README.md) — product overview and quick start
- [`HOW_IT_WORKS.md`](HOW_IT_WORKS.md) — request flow walkthrough
- [`DEEP_REVIEW.md`](DEEP_REVIEW.md) — detailed review findings and fix status
