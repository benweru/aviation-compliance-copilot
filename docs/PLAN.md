# Build plan (priority order: cut from the bottom)

Deadline: live URL + recording by Sunday 13 Dec 2026, night EAT. Interview: Mon 14 Dec, 11:00 EAT.

| #   | Item                                                                                               | Status                                                                                                                         |
| --- | -------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------ |
| 1   | Regulations ingested as clauses (pgvector)                                                         | Done in phase 1                                                                                                                |
| 2   | Licence application workflow (Submitted → Under review → Approved / Rejected, plus Info requested) | Done in phase 1                                                                                                                |
| 3   | Cited findings (clause ids checked in code)                                                        | Done in phase 1                                                                                                                |
| 4   | Evaluation set (synthetic cases with planted defects) and metrics                                  | Done in phase 2: 36 cases, `avco:eval`, `/evaluation`. Offline precision, recall and citation accuracy are 1.0, injection 4/4. |
| 5   | Hash-chained audit trail                                                                           | Done in phase 2: `audit_events` with a SHA-256 chain, append-only triggers, `avco:audit-verify` and `/audit`.                  |
| 6   | Extras: microservices behind an API gateway, fee / payment step                                    | Not scheduled. Not built.                                                                                                      |

## What was done

`RegulationParser` reads the Legal Notice 95 PDF with `pdftotext -bbox` and stores citable clauses. `avco:ingest-regulations` upserts them and, when a key is set, stores 768-dimension embeddings.

`ClauseSearch` merges Postgres full-text with pgvector cosine distance using reciprocal rank fusion (`k = 60`). With no key, keyword search still runs.

`ApplicationWorkflow` is the only writer of status. `ApplicationStatus` holds the allowed moves. `ApplicationPolicy` gates every action. `status_changes` records who moved a file, from where, to where, and why.

`RuleChecks` flags expired or wrong-class medicals, age under 17, short hours, hour mismatches, name problems, and date-of-birth mismatches. Each rule stores a `clause_ref`. A rule whose clause is not in the table is dropped.

`LlmGateway` is the only call to the model. `AVCO_AI_OFFLINE=true`, or an empty key, skips the model. Rule checks still run.

`CitationVerifier` drops a citation whose ref is missing or, for AI findings, not in the retrieved list. A quote that is too short or not close enough stays visible and is marked not verified.

The review screen (`resources/js/pages/review/show.tsx`) shows the documents, findings, extracted fields, and logbook. The inspector records the decision.

`DatabaseSeeder` and `DemoApplicationsSeeder` create four demo users and eight synthetic PPL(A) files. `render.yaml` plus `docker/start.sh` boot the same app on Render Free with Neon.

## Next

Items 4 and 5 are built, along with resubmit after "info requested". Open follow-ups are listed in `docs/CODE_REVIEW.md`. Next, in order: object storage for uploads, the audit event inside the check transaction, replacement uploads on resubmit, a live-model evaluation on a held-out set.

Item 6 waits until more than one team would deploy the pieces separately. It is not the next move.
