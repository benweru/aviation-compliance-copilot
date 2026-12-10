# AvCo: Aviation Compliance Co-pilot

AvCo is an AI-assisted compliance co-pilot for civil aviation regulators. It covers the licence application workflow, AI field extraction, and compliance findings that each cite the exact regulation clause, with a human inspector making every decision. It also keeps a tamper-evident, hash-chained audit trail.

> **Synthetic data only.** No real applicant or client data is ever sent to an AI model.

## Planned stack
- Laravel 13 (PHP 8.4) with the React + Inertia starter kit (TypeScript, shadcn/ui, Tailwind)
- PostgreSQL + pgvector for regulation clauses and hybrid search
- Laravel queues for event-driven audit and processing
- The official `laravel/ai` SDK behind a single `LlmGateway` service

## Knowledge base
Kenya Civil Aviation (Personnel Licensing) Regulations, 2018 (Legal Notice 95 of 2018), split into individual clauses.

## Status
The repo is initialised. The build is not started yet; see `docs/PLAN.md`.
