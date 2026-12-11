## Summary

<!-- What changed and why, in 1-3 sentences. Link the issue if there is one. -->

## Type of change

- [ ] `feat` new capability
- [ ] `fix` bug fix
- [ ] `chore` / `ci` / `docs` / `refactor` (no behaviour change)

## Verification

- [ ] `php artisan test` passes locally (Postgres + pgvector)
- [ ] `./vendor/bin/pint --test` is clean
- [ ] `npm run types:check`, `npm run check` and `npm run build` pass (if the frontend changed)
- [ ] New or changed migrations run on a fresh database and are safe on the existing Render/Neon one (pgvector extension, indexes)
- [ ] CI is green on this PR (backend, frontend, docker)

## Compliance and audit impact

- [ ] Findings still cite a real regulation clause (citation verifier unchanged or covered by tests)
- [ ] Audit trail hash chain and workflow transitions are unaffected, or tests were updated
- [ ] No secrets, real personal data or API keys in the diff (demo data is synthetic)

## Notes for the reviewer

<!-- Risks, follow-ups, screenshots for UI changes. -->
