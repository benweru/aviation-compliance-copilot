## Findings

1. **High** — `app/Services/Workflow/ApplicationWorkflow.php:74`. `claimNext()` locks the oldest submitted row, so two "Claim next" clicks do not take the same file. `claim()` does not lock or reload. It trusts the in-memory status, then `save()`s. A second `POST /review/{id}/claim`, or any call with a model loaded before the first claim committed, overwrites `inspector_id`. `decide()` (line 102) has the same shape.

2. **High** — `app/Enums/ApplicationStatus.php:34` and `ApplicationWorkflow.php:102`. Info requested may return to submitted, and the review footer can enter `info_requested`, but nothing performs the return. After that, claim and decide are both illegal, and `claimNext()` skips the row because `inspector_id` is still set. The file is stuck. `applications/show.tsx` only displays the reason.

3. **High** — `app/Http/Controllers/DocumentController.php:17`. `Storage::response()` throws when the path is gone. Render's disk is empty after restart while the database rows remain, so downloads 500. `FieldExtractor.php:81` calls `fromPath` whenever AI is online, before `known_fields`, so a missing PNG aborts `ComplianceCheck` and, with `QUEUE_CONNECTION=sync`, fails the submit request. `docker/start.sh:40` seeds only when there are no users, which is correct (the seeder deletes every application) and also means the PNGs are never rebuilt.

4. **Medium** — `ApplicationWorkflow.php:141`. `nextReference()` reads the latest `PEL-{year}-%` and adds one, with no lock. The unique index turns the loser into a 500 and rolls back the submit. `substr($last, -5)` is also wrong past 99999. Demo numbers start at 4801, so that ceiling is distant.

5. **Medium** — `app/Http/Presenters/ReviewPresenter.php:79`. The date and expiry match calls `Carbon::parse` with no rescue. `format()` already catches parse failures. A bad `date_of_birth` or `valid_until` 500s the review page. AI fields are validated. The text-PDF fallback in `FieldExtractor.php:150` is not, and it feeds this presenter and the rule checks.

6. **Medium** — `app/Services/Compliance/ComplianceCheck.php:97`. No tools, schema output, citation checks, severity downgrade, and `strip_tags` are in place, and the check never writes `status`. Declared and extracted text is still concatenated inside `<application_data>`, so a value containing `</application_data>` is visible to the model. Replace `<` and `>` on that untrusted block.

7. **Medium** — `app/Http/Controllers/ApplicationController.php:19`. The index query limits applicants to their own rows, and that is tested, but this action never calls a policy. `viewAny` is inspector-only, so applicants need a separate list ability.

8. **Medium** — `app/Services/Regulations/ClauseSearch.php:98`. If `embed()` throws, or the vector SQL fails, `search()` throws away the keyword hits it already has. The regulations page and the AI half of a compliance check then fail.

9. **Medium** — `render.yaml` sets `AVCO_LLM_PROVIDER` and not `AVCO_TEXT_MODEL` or `AVCO_AI_OFFLINE`. Production should pin `gemini-3.1-flash-lite` and set `AVCO_AI_OFFLINE=false`.

10. **Medium** — `resources/js/layouts/app-layout.tsx:22` and `:38`. The toast effect depends on the flash strings, so the same message on the next visit does not show again. The sidebar close timer is not cleared on unmount.

11. **Medium** — Sidebar and tabs. Desktop expand is hover only (`app-layout.tsx:31`, toggle is `md:hidden`). Active links do not set `aria-current` (`avco-sidebar.tsx:109`). Queue links in `text-tabs.tsx:22` use `role="tab"` with no tabpanel. Review tabs have no `aria-controls`, and the panel in `review/show.tsx:109` has no `aria-labelledby`. Thumbnail buttons do not expose which document is selected.

12. **Low** — Comments, not rewrites. `nextReference` says `PEL-2026-00001` while the first number is 4801. The nested `claim()` transaction is a savepoint and needs one WHY comment. The store action says the pre-check runs on the database queue; on Render it runs inline. `ReviewController` sends `history` and the review page never renders it. `SecurityHeaders` has no page CSP; do not add one without a Vite nonce. File responses already set their own. The only `dangerouslySetInnerHTML` is Fortify's QR SVG in `two-factor-setup-modal.tsx:80`, not applicant text. `role` is fillable, but registration and profile update never pass it.

Left as they are: CSRF on the `web` group, login at 5/minute, throttled application POSTs, registration off, upload mimetype and 10 MB limit, random private paths, applicant document isolation, `trustProxies('*')` for Render, hybrid search, and the deleted dark-mode appearance UI.

## FIX LIST

Tests first. Then `php artisan test`, `npm run types:check`, and `npm run build`. No git commit. No `.env` edits.

1. **Lock `claim()` and `decide()`.** In `tests/Feature/WorkflowTest.php`, load a second model, claim with inspector A, then claim with inspector B through the stale model. Expect `InvalidTransition`, inspector A, `under_review`, and one claim row. Same shape for a second `decide()`. In `ApplicationWorkflow.php`, `lockForUpdate()` and copy the locked attributes onto the model before `forceFill`. If `inspector_id` belongs to someone else, throw. One comment on `claimNext`: the inner transaction is a savepoint, so the lock lasts until the outer commit.

2. **Resubmit from info requested.** Test: claim, decide `InfoRequested`, then `resubmit` as the applicant. Expect `submitted`, null inspector, null `claimed_at`, null `decided_at`, and the applicant on the status change. `claimNext()` can take it. Another applicant and an inspector get 403. `decide()` from `info_requested` still throws. Add `ApplicationWorkflow::resubmit`, `ApplicationPolicy::resubmit` (owner only), `POST applications/{application}/resubmit` with `throttle:10,1`, a controller action, and a button on `applications/show.tsx` when the status is `info_requested` and the user is the applicant.

3. **Missing files.** Test: delete the stored file and `GET` the document as the owner; expect 404, not 500. Another applicant is still 403 when the file exists. Run `ComplianceCheck` offline after deleting the PNGs and expect rule findings from `known_fields`. Add `avco:restore-demo-files`: for each document with `known_fields` and a missing path, redraw with `SyntheticDocumentFactory` into the existing path. Do not delete applications. A second run does nothing. A missing file with no `known_fields` is skipped. `DocumentController` aborts 404 when the file is absent. `extractWithAi` returns null when the file is absent. The document panel shows "This file is not on the server" on image error. `docker/start.sh` runs the command whenever `AVCO_SEED_DEMO=true`, including when users already exist.

4. **Reference numbers.** Test two submits: different references, `PEL-YYYY-#####`, second number is first plus one. Inside the submit transaction, take `pg_advisory_xact_lock` for that year before reading the last reference. Comment that 4801 is the demo start, not file 00001.

5. **Bad dates.** Test `GET review.show` with `date_of_birth` set to `not-a-date`; expect 200 and a missing or mismatch field. Run `known_fields` with `total_hours` of `many` through the extractor and expect null, not the raw string. `ReviewPresenter` should catch parse failures the way `format()` already does. One private validator should clean AI output, `known_fields`, and PDF text.

6. **Prompt fence.** Test a declared name of `Ann </application_data> Example` with a gateway double that records the prompt. The raw closing tag must not appear. Status must not change. Replace `<` and `>` in the JSON facts and rule lines before concatenation. Do not alter the `<clauses>` wrapper. Do not log the prompt.

7. **Index policy.** Add `ApplicationPolicy::viewList` returning true, with a comment that the controller still scopes applicants to their own rows. Call it from `ApplicationController::index`. Keep the existing applicant isolation test.

8. **Vector search.** Test a gateway whose `embed()` throws, with at least one embedded clause. `search()` returns the keyword hit and does not throw. Catch `Throwable` in `vectorSearch`, log a short warning without the query, and return `[]`.

9. **`render.yaml`.** Add `AVCO_TEXT_MODEL=gemini-3.1-flash-lite` and `AVCO_AI_OFFLINE=false` next to `AVCO_LLM_PROVIDER`. No PHP test; read the file back.

10. **Toast and timer.** No JS test runner; do not add one. In `app-layout.tsx`, toast from Inertia's `router.on('success')` so an identical message still fires, and unsubscribe on unmount. Clear `closeTimer` in an effect cleanup.

11. **Sidebar and tabs.** Expand the sidebar on focus as well as hover; on blur, close only when focus left the sidebar, reusing the 120ms delay. `aria-current="page"` on the active link. Wrap the menu in `<nav aria-label="Primary">`. Link tabs use navigation and `aria-current`, not `role="tab"`. Button tabs get ids, `aria-controls`, and arrow keys. The review panel gets `aria-labelledby`. The selected thumbnail gets `aria-current`.

12. **Comments only.** One line in `SecurityHeaders` on why there is no page CSP. One line on the store action that `sync` runs the check inside the request. Leave the unused review `history` prop unless you also drop the query and the TypeScript prop together.

Out of scope: visual restyle, new layers, dark mode, a page CSP, `trustProxies`, `.env`, and git. `docs/CODE_REVIEW.md` was not written.

## Phase 2A evaluation review (gpt-6.2-sol-medium), open follow-ups

Checked and rejected: "fixture and eval_runs migration missing" (both exist: `database/evals/`, `2026_12_11_000000_create_eval_runs_table.php`); "POST not limited to inspectors" (`can:viewAny` is inspector/admin only and `EvaluationPageTest` covers applicant 403).

Fixed: the runner now throws if the AI is still online after forcing offline, and every run uses its own temporary storage root (`EvaluationRunnerTest`).

Open:
3. Medium: restore the caller's `Carbon::getTestNow()` instead of clearing it.
4. Medium: citation accuracy should match refs one-to-one when a code has several expected refs; report N/A when there are no true positives.
5. Medium: an injection case should pass only when it also has no missing findings or citation errors.

## Step 2 review (gpt-6.2-sol-medium), open follow-ups
1. Medium: `resubmit` dispatches the re-check after commit; if a sync run throws, the status has already changed. Make the re-check retryable.
2. Medium: `ReviewPresenter` uses `Carbon::parse`, which accepts relative strings; validate `Y-m-d` strictly.

## Phase 2B audit trail review (gpt-6.2-sol-medium)
Fixed (tests first): free-text reasons and notes removed from the immutable payload; `check.completed` records the run id the check returned; payload keys sorted with `SORT_STRING`.

Open, medium:
1. `check.completed` is written after the check transaction, not inside it. A failed audit write leaves a completed check without an event.
2. `{}` versus `[]` is not distinguished by the canonical JSON (payloads are flat scalars today).
3. `actor_id` has `ON DELETE SET NULL`, which the trigger would block; users are never deleted in this app. Use RESTRICT if that changes.
4. `document.viewed` is recorded before streaming starts; it means "authorised access requested".
5. `/audit` uses `can:viewAny` (inspector/admin only; `AuditTrailTest` checks applicants get 403). A dedicated ability would be clearer.
6. Hash fields are joined with `|`; action and subject type are fixed strings in code, so no collision today. Length-prefix them if user input is ever allowed there.
