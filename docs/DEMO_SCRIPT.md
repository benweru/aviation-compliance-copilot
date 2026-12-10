# AvCo demo script (3–4 minutes)

For the Seabury interview, Mon 14 Dec 2026, 11:00 EAT. All data is synthetic. Password for every account is `password`.

**Before you start (5 minutes ahead):** open the live URL once so Render wakes up (a free instance sleeps after about 15 minutes idle, and Neon wakes too). Check you are on a freshly seeded demo: from a shell, `php artisan db:seed --force` resets the eight applications (audit events are kept, which is fine). Two browser windows: one for the inspector, one private window for the applicant.

## 1. Frame it (20 s)

"AvCo is a co-pilot for licensing inspectors. It reads KCAA Legal Notice 95 of 2018, checks a Private Pilot Licence application, and cites the clause for every finding. The AI suggests, the inspector decides. Everything you see is synthetic data."

## 2. Inspector and queue (30 s)

- Sign in as `inspector@avco.test` (Daniel Kiprop).
- Queue: eight applications, status tabs, days waiting against the 10-day SLA, flags per file.
- Hover the left edge: the sidebar expands from icons to labels.

## 3. Review PEL-2026-04804, Lucy Chebet Kirui (60 s)

- Open her row. Left: the medical certificate image with thumbnails for logbook and ID.
- Findings tab: four flags, each with its clause. Total hours 34 against the 40 h minimum (Reg 44(1)), solo 8 against 10, solo cross-country 3.5 against 5, and declared 45 h against 34 h in the logbook (Reg 31(1)).
- Say: "The rules are plain code, no model. Each citation is checked in code: the clause must exist and must have been retrieved. An AI suggestion with a made-up clause is dropped or marked not verified."
- Show the Extracted fields and Logbook tabs for a few seconds.
- Mention the mode line at the bottom of the sidebar: "AI live (Gemini)" or "AI offline, rule checks only". Both work.

## 4. Request information (30 s)

- At the bottom: choose Request more information, type a reason ("Please confirm your solo cross-country hours and send the logbook page"), submit. The status becomes "Info requested".
- Say: "Only an inspector can change status, and a reason is required."

## 5. Applicant resubmits (40 s)

- In the private window sign in as `applicant2@avco.test` (Faith Njeri Mwangi; she submitted 04804). Open the application.
- The card shows the inspector's reason and an answer box. Type a short answer and Resubmit.
- Back in the inspector window: the file is in the queue again as Submitted, re-checked, and "Claim next application" can take it.

## 6. Evaluation (30 s)

- Open Evaluation in the sidebar: 36 synthetic cases, precision and recall per rule, citation accuracy, and 4 prompt-injection cases (instructions hidden in form text that must not change anything).
- Say: "Today every score is 1.0 offline. That tests my rules and my citation checks, not the model. Judging the live model needs a held-out set written by someone else."
- Optional: Run evaluation (takes a few seconds, rolls back everything it creates).

## 7. Audit trail (30 s)

- Open Audit trail: every submit, claim, decision, resubmit, check and document view, each with a short hash; badge "Chain verified".
- Say: "Each row stores the hash of the one before. The table is append-only, enforced by the model and by Postgres triggers. If anyone edits a row, verification names the first broken sequence."
- If you have a shell: `php artisan avco:audit-verify` prints "Chain verified" and exits 0.

## 8. Regulations search (20 s)

- Open Regulations, search "medical certificate private pilot". Reg 41(e) comes first.
- Say: "Hybrid search: Postgres full text plus pgvector meaning, merged with Reciprocal Rank Fusion. 748 clauses from the regulation PDF."

## If something goes wrong

- Slow first page: Render cold start; wait 30–60 s (Neon wake-up can add more).
- A document image is missing: files on Render's disk vanish on restart; run `php artisan avco:restore-demo-files`.
- AI errors or rate limits: the app falls back to rule checks automatically; set `AVCO_AI_OFFLINE=true` to be certain.
- Questions about code: `docs/HOW_IT_WORKS.md` has the request lifecycle, folder map and 16 interview questions. Code was written with the Grok Build and Cursor coding agents under my direction, reviewed, and tested (115 tests); say what you checked and be ready to explain any file.
