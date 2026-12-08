# Initial Audit Summary

## Revision and boundaries

- Audited commit: `2ceca6cb09359e45029263cc2dfa8705fd39710d`; source-level application baseline: `d806c3444b6469ccf7a750ba59aa411c147f3d3a`.
- Local-only audit. The live website was not tested. No application code, dependencies, migrations, configuration, or lockfiles were changed.
- The five installed audit skills' manual workflows were applied. Optional `auditor:*` Artisan commands are not installed; none were run or claimed.
- All reproductions used disposable in-memory SQLite test data. No database was reset.

## Prioritized actionable findings

| Priority | ID | Severity / status | Finding | Evidence |
| ---: | --- | --- | --- | --- |
| 1 | SEC-001 | High / confirmed | A public registrant can create a `Super Admin` role and assign it to an administrator account; the Gate then grants that role every ability. Ordinary authenticated users can also reach the unprotected invoice-approval and purchase-store routes. | Successful registration-to-role escalation and invoice approval probes; route middleware is only `web, auth`. See `docs/SECURITY_REPORT.md`. |
| 2 | SEC-002 | Medium / confirmed | Any authenticated user can delete an invoice with a GET request. | In-memory GET probe removed the invoice row. See `docs/SECURITY_REPORT.md`. |
| 3 | ARC-001 | Medium / confirmed | A malformed later purchase line returns HTTP 500 after earlier lines in the batch have already been saved. | In-memory two-line probe left one purchase row after failure. See `docs/CODE_REVIEW_REPORT.md`. |
| 4 | DB-001 | Medium / confirmed | Purchase rows accept nonexistent supplier, category, and product IDs, creating unresolved relationships. | Local POST returned 302 and persisted nonexistent references; product relation resolved to `null`. See `docs/DATABASE_REPORT.md`. |
| 5 | PER-001 | Medium / confirmed | Invoice approval performs four targeted SELECTs per detail; the measured count rose from 4 at one detail to 40 at ten. | Repeatable in-memory query log; timing is explicitly local and synthetic. See `docs/PERFORMANCE_REPORT.md`. |
| 6 | TEST-001 | Medium / confirmed | Existing tests do not cover the demonstrated authorization and purchase-integrity boundaries. | Existing 25-test baseline covers auth/profile flows but not these mutations; audit probes reproduced the behaviors. See `docs/TESTING_REPORT.md`. |
| 7 | SEC-003 | Medium if valid / suspected | The public login template contains prefilled credential-like values; validity was not established and values are redacted. | Source evidence only. Not counted as a confirmed exposure. See `docs/SECURITY_REPORT.md`. |

These are distinct findings rather than duplicated symptoms: route authorization, destructive HTTP method, purchase transaction atomicity, purchase referential integrity, approval query amplification, and missing regression coverage.

## Checks performed

- Inspected routes, middleware, controller behavior, relevant model relationships, migrations, existing tests, and installed skill instructions.
- `php artisan route:list --json` confirmed the sensitive route middleware and showed that purchase approval is separately permission-protected.
- Confirmed `auditor:*` commands are unavailable using `php artisan list --raw`.
- Ran isolated in-memory probes for the findings. The performance probe used five requests at each workload and recorded query counts and timing medians; see `docs/PERFORMANCE_REPORT.md`.
- Full test suite including the audit-only evidence probe: **31 passed, 81 assertions**, using in-memory SQLite. The prior baseline-only result remains 25 passed, 62 assertions.
- Existing baseline checks and setup warnings are recorded in `docs/BASELINE.md`.

## Rejected or limited claims

- Purchase approval is not reported as an authorization bypass: its route requires `permission:approval.purchase.approve` and `permission:approval.purchase.list`, and the ordinary probe user received 403.
- Missing indexes were not elevated to a performance finding because the local tables were empty and no representative query-plan or production workload evidence was available.
- The login-form values are only a suspected exposure; no claim is made that they are valid credentials.
- Composer/npm advisories are dependency warnings, not demonstrated application defects; see `docs/BASELINE.md`.
- Performance timings are not production latency and no after-change measurement exists because this was a read-only audit.

## Stop point

No fixes were applied. Findings and suggested verification steps are ready for review before any remediation.
