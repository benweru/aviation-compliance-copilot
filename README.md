# AvCo: Aviation Compliance Co-pilot

An inspector's co-pilot for a civil aviation authority. It reads a personnel-licensing regulation, checks a Private Pilot Licence (Aeroplane) application, and cites the clause. The inspector records every decision.

> **Synthetic data only.** No real applicant or client data is in this demo. Seabury does not put client data into AI tools. AvCo can run with the key unset: rule checks only, no model call.

## Built

- Regulation ingest and search
- Submit, queue, claim, and decide for PPL(A) only (`LicenceType` has one case, `PplA`)
- Rule checks that do not call a model
- Optional AI findings that cannot change status and cannot be saved as blocking
- Citation check
- Review screen
- Private document download
- Demo seed
- Fortify login (registration and password reset are commented out in `config/fortify.php`)
- Row locks on claim and decide, a per-year lock on reference numbers, and `<`/`>` escaping of text sent to the model
- `php artisan avco:restore-demo-files` redraws seeded PNGs after a disk wipe

## Phase 2

- **Evaluation set (built).** 36 synthetic PPL(A) cases in `database/evals/ppl_a_cases.php`, scored by `php artisan avco:eval` and shown on `/evaluation`: precision and recall per rule, citation accuracy, and 4 prompt-injection cases. Offline result today: precision 1.0, recall 1.0, citation accuracy 1.0, injection 4/4.
- **Hash-chained audit trail (built).** `audit_events` is append-only (model guard plus Postgres triggers). Each row stores the SHA-256 of the previous one. `php artisan avco:audit-verify` walks the chain and `/audit` shows it.
- **Resubmit (built).** When an inspector requests information, the applicant answers on the application page and the file returns to the queue.
- Not built: a microservices split and a fee step (`docs/PLAN.md`, item 6).

## Stack

Laravel 13, PHP 8.4 (`composer.json` allows `^8.3`; the Docker image is `php:8.4`), Inertia v3, React 19, TypeScript, shadcn/ui, Tailwind v4, PostgreSQL 17 with pgvector, `laravel/ai` model calls through `app/Services/LlmGateway.php`, and Vite. Design tokens are the light palette. See Design.

## Design

`resources/css/app.css` sets colours on `:root` and has no `.dark` block and no theme toggle. Leftover `dark:` classes in starter components never apply: `app.css` ties the `dark` variant to a `.dark` class that the app never sets (`@custom-variant dark`). The two-factor modal forces appearance `'light'`, and `resources/js/components/ui/sonner.tsx` sets `theme="light"`.

Navy `#194271` is `--primary`. The font is Geist. Body text is 15px with a 24px line height.

The left sidebar is icons until the pointer hovers it (`resources/js/layouts/app-layout.tsx`, `resources/js/components/avco/avco-sidebar.tsx`).

The wordmark "Co" is `#AD4D4C` (`--coral-ink`, class `text-coral-ink`). The focus ring is a lighter coral, `#E37463`, drawn as a 3px shadow at 25% opacity (`--ring: #e37463`, and `:focus-visible`). The CSS comment says coral is only for that ring and the wordmark. The active sidebar item also paints a 2px bar with `before:bg-ring`, so it reuses the ring colour. The regulations search box uses the same 25% coral shadow while it is focused.

## Screenshots

Sign-in page. The wordmark, "Sign in to AvCo", a passkey button, email and password, and the demo hint. The hint lists `applicant@avco.test`, `inspector@avco.test`, and `admin@avco.test`. It does not list `applicant2@avco.test`.

![Login](docs/screenshots/01-login.png)

Review queue with the sidebar collapsed to icons. "6 applications are waiting." Filters show All 8, Submitted 4, Under review 2, Info requested 0, Approved 1, Rejected 1. Lucy Chebet Kirui is under review, with 4 flags and "13 days, overdue".

![Review queue](docs/screenshots/02-queue.png)

The same queue with the sidebar expanded over the page. Labels: Queue, Applications, Regulations, Audit trail, Evaluation. The footer reads "AI live (Gemini)" and "Daniel Kiprop, Inspector". The expanded bar covers the reference column.

![Queue with the sidebar expanded](docs/screenshots/03-queue-sidebar-expanded.png)

Review of Lucy Chebet Kirui, `PEL-2026-04804`, status Under review. The Findings tab says "AI live (Gemini)" and lists four rule checks under "Needs your attention": total time, solo, solo cross-country (all `Reg 44(1)`), and a logbook mismatch (`Reg 31(1)`). Reject is selected, so the button reads "Record rejection".

![Review findings](docs/screenshots/04-review-findings.png)

The same file on Extracted fields. Total flight time is 34 h extracted and 45 h declared, with the note "Does not match logbook".

![Extracted fields](docs/screenshots/05-review-fields.png)

The Logbook tab. Logged total 34 h and declared 45 h are in red. The sentence says the logbook is 6 h short of the 40 h needed for PPL(A).

![Logbook cross-check](docs/screenshots/06-review-logbook.png)

Regulations search for "medical certificate private pilot". The header says 748 clauses. The line under the box says "Hybrid search: keywords plus meaning (pgvector)". The first hit is `Reg 41(e)`.

![Regulations search](docs/screenshots/07-regulations-search.png)

Evaluation page: metrics from the 36-case set.

![Evaluation](docs/screenshots/11-evaluation.png)

Audit trail: hash-chained events with a "Chain verified" badge.

![Audit trail](docs/screenshots/12-audit-trail.png)

Applicant form for a new PPL(A) first issue. Nationality is prefilled "Kenyan". Medical class is Class 2. The documents note says PDF, PNG, or JPG, up to 10 MB, synthetic documents only.

![New application](docs/screenshots/09-applicant-create.png)

Applicant list for Brian Otieno Omondi (initials BO). Four of his files: two submitted, one under review, one approved.

![My applications](docs/screenshots/10-applicant-applications.png)

## Local setup

1. PHP 8.4 with `pgsql`, `pdo_pgsql`, `mbstring`, `xml`, `curl`, `zip`, `gd`, `intl`, and `bcmath` (the same extensions as the Docker build stage).
2. Composer.
3. Node 24. The Docker build installs it from NodeSource `setup_24.x`. Vite runs `php artisan wayfinder:generate`, so the asset build needs PHP and Node together.
4. PostgreSQL 17 with the `vector` extension (pgvector).
5. `poppler-utils`, which provides `pdftotext`.

Then:

```text
cp .env.example .env
php artisan key:generate
```

Create a database named `avco`, and a second database named `avco_test` for tests. User `avco`, password `avco`, host `127.0.0.1`.

```text
php artisan migrate
php artisan avco:ingest-regulations
php artisan db:seed
npm ci
npm run build
php artisan serve
```

`avco:ingest-regulations` writes embeddings only when `GEMINI_API_KEY` is set and `AVCO_AI_OFFLINE` is not true. Without a key it still loads the clauses, and full-text search works.

Optional, for live AI findings and embeddings: set `GEMINI_API_KEY`, and set `AVCO_TEXT_MODEL=gemini-3.1-flash-lite`.

Queue. A new submission calls `RunComplianceCheck::dispatch` from `ApplicationController::store`. With `QUEUE_CONNECTION=database` (the value in `.env.example`) that job waits until you run `php artisan queue:work`. The seeder calls `ComplianceCheck::run` itself, so the eight demo files already have findings and do not need the worker. Render sets `QUEUE_CONNECTION=sync`, so on the hosted app the job runs inside the web request.

## Demo accounts

Password `password` for every row. These accounts are for the demo only.

| Email | Name | Role |
| --- | --- | --- |
| applicant@avco.test | Brian Otieno Omondi | Applicant |
| applicant2@avco.test | Faith Njeri Mwangi | Applicant |
| inspector@avco.test | Daniel Kiprop | Inspector |
| admin@avco.test | Grace Wanjiku | Admin |

The login page prints the first, third, and fourth addresses when `AVCO_SHOW_DEMO_LOGINS` is true. It omits `applicant2@avco.test`.

## Tests

```text
php artisan test
```

Other commands: `php artisan avco:eval` (run the evaluation set), `php artisan avco:audit-verify` (exit 0 when the audit chain is intact, 1 with the first broken sequence), `php artisan avco:restore-demo-files`.

`phpunit.xml` forces `DB_CONNECTION=pgsql`, `DB_DATABASE=avco_test`, and `AVCO_AI_OFFLINE=true`. Tests do not use SQLite.

## More

- [How it works](docs/HOW_IT_WORKS.md)
- [Deploy](docs/DEPLOY.md)
- [Build plan](docs/PLAN.md)
- [Demo script](docs/DEMO_SCRIPT.md)
- [Code review notes](docs/CODE_REVIEW.md)
