<div align="center">

# AvCo · Aviation Compliance Co-pilot

**AI-assisted pilot licence review, grounded in Kenya's civil aviation regulations, with every finding cited to the clause it relies on.**

![Laravel](https://img.shields.io/badge/Laravel_13-FF2D20?logo=laravel&logoColor=white)
![PHP](https://img.shields.io/badge/PHP_8.4-777BB4?logo=php&logoColor=white)
![React](https://img.shields.io/badge/React_19-20232A?logo=react&logoColor=61DAFB)
![TypeScript](https://img.shields.io/badge/TypeScript-3178C6?logo=typescript&logoColor=white)
![PostgreSQL](https://img.shields.io/badge/PostgreSQL_17_+_pgvector-4169E1?logo=postgresql&logoColor=white)
![Gemini](https://img.shields.io/badge/Gemini-8E75B2?logo=googlegemini&logoColor=white)
![Docker](https://img.shields.io/badge/Docker-2496ED?logo=docker&logoColor=white)
![Tests](https://img.shields.io/badge/tests-129_passing-2ea44f)

![AvCo review workspace](docs/screenshots/04-review-findings.png)

</div>

**Architecture (data structures, FSM, security, CI):** [`docs/ARCHITECTURE.md`](docs/ARCHITECTURE.md)

## The problem

Before anyone can fly, a civil aviation authority has to confirm they meet the licensing standards: age, flight experience, a valid medical certificate of the right class, and a consistent identity. In Kenya these rules sit in the **Civil Aviation (Personnel Licensing) Regulations, Legal Notice 95 of 2018 (KCAA)**, which follow ICAO Annex 1. Checking applications against them is largely manual. That makes it slow and inconsistent, and the decisions are hard to audit afterwards.

## What AvCo does

AvCo reads an application and its documents, checks them against the actual regulations, and gives a human inspector a pre-checked file. Each finding comes with a severity and the exact clause behind it. **The inspector always makes the decision.**

| Capability                     | What it means                                                                                                                                                                                                                                                       |
| ------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Regulation knowledge base**  | The KCAA regulations, split into **748 clauses across 212 regulations**, searchable by keyword and by meaning (PostgreSQL full-text search plus pgvector).                                                                                                          |
| **Licensing workflow**         | Applicants submit; inspectors claim, review, approve, reject or request information; applicants resubmit. Status changes are enforced and protected by row locks.                                                                                                   |
| **Cited findings**             | Fields are extracted from the documents, then checked by deterministic rules (age, medical class and validity, flight hours, identity consistency) and AI observations. **Every citation is verified against the real clause**, and unsupported claims are dropped. |
| **Measured accuracy**          | A 36-case evaluation set reports precision, recall and citation accuracy for each rule, plus prompt-injection resistance (`php artisan avco:eval`).                                                                                                                 |
| **Tamper-evident audit trail** | An append-only, hash-chained log of every action, enforced by database triggers and checked with `php artisan avco:audit-verify`.                                                                                                                                   |

## Why it matters for aviation

- **Safety:** unqualified applicants are flagged consistently, and every flag is backed by the law.
- **Speed:** inspectors start from a pre-checked file instead of a blank page.
- **Consistency:** the same rules and the same citations apply whichever inspector reviews the file.
- **Oversight readiness:** the audit trail shows who decided what, when, and on what legal basis, which is the traceability that regulators and ICAO-style audits expect.
- **Trustworthy AI:** the AI can't invent legal grounds, untrusted document text is escaped before it reaches the model, and accuracy is measured rather than assumed.

## Screenshots

| Inspector queue                                            | Evaluation metrics                                |
| ---------------------------------------------------------- | ------------------------------------------------- |
| ![Queue](docs/screenshots/02-queue.png)                    | ![Evaluation](docs/screenshots/11-evaluation.png) |
| **Regulation search**                                      | **Audit trail**                                   |
| ![Regulations](docs/screenshots/07-regulations-search.png) | ![Audit](docs/screenshots/12-audit-trail.png)     |

More screenshots are in [`docs/screenshots/`](docs/screenshots/).

## Architecture

```mermaid
flowchart LR
  A[Applicant] -->|submits documents| W[Laravel app]
  W --> X[Field extraction]
  X --> R[Rule checks]
  X --> S[Hybrid clause search\nPostgreSQL FTS + pgvector]
  S --> L[LlmGateway\nGemini]
  R --> C[Citation verifier]
  L --> C
  C --> F[Cited findings]
  F --> I[Inspector review UI\nReact + Inertia]
  I -->|decision| W
  W --> AU[(Hash-chained audit log)]
```

| Layer    | Technology                                                                   |
| -------- | ---------------------------------------------------------------------------- |
| Backend  | Laravel 13, PHP 8.4, Policies and role-based access, database queue          |
| Frontend | React 19, TypeScript, Inertia, shadcn/ui, Tailwind CSS v4                    |
| Data     | PostgreSQL 17 with pgvector (hybrid full-text and vector search)             |
| AI       | Gemini through one `LlmGateway` class (Laravel AI SDK), with an offline mode |
| Delivery | Docker (FrankenPHP), Render and Neon                                         |

**Security:** role-based policies, rate limiting, security headers, no self-registration, safe document streaming, prompt-injection escaping, citation verification, and an immutable audit log.

## Engineering quality

- **129 automated tests** (PHPUnit feature and unit tests), TypeScript type checks and production builds on every change.
- Every feature goes through a plan, a review of the plan, the build and a code review, using **different AI models for building and reviewing** so the review is independent.
- Review findings and their fixes are tracked in [`docs/CODE_REVIEW.md`](docs/CODE_REVIEW.md).
- More reading: [How it works](docs/HOW_IT_WORKS.md), [Deployment](docs/DEPLOY.md), [Plan](docs/PLAN.md) and the [demo script](docs/DEMO_SCRIPT.md).

## Scope and data

This is a prototype built on **synthetic applicant data**. It covers student and private pilot rules (age, medical, hours, identity), not all of Legal Notice 95. It supports human inspectors and does not replace them.

## Run it locally

### Prerequisites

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

### Demo accounts

Password `password` for every row. These accounts are for the demo only.

| Email                  | Name                                                                     | Role      |
| ---------------------- | ------------------------------------------------------------------------ | --------- |
| applicant@avco.test    | Brian Otieno Omondi                                                      | Applicant |
| applicant2@avco.test   | Faith Njeri Mwangi                                                       | Applicant |
| applicant3-8@avco.test | One per remaining demo pilot (Hassan, Lucy, Peter, Sharon, Kevin, Mercy) | Applicant |
| inspector@avco.test    | Daniel Kiprop                                                            | Inspector |
| admin@avco.test        | Grace Wanjiku                                                            | Admin     |

The login page prints the applicant@, inspector@ and admin@ addresses when `AVCO_SHOW_DEMO_LOGINS` is true. It omits `applicant2@avco.test`.

### Tests

```text
php artisan test
```

Other commands: `php artisan avco:eval` (run the evaluation set), `php artisan avco:audit-verify` (exit 0 when the audit chain is intact, 1 with the first broken sequence), `php artisan avco:restore-demo-files`.

`phpunit.xml` forces `DB_CONNECTION=pgsql`, `DB_DATABASE=avco_test`, and `AVCO_AI_OFFLINE=true`. Tests do not use SQLite.

## Author

**Ben Waweru Maina**, software developer, Nairobi. [GitHub @benweru](https://github.com/benweru)
