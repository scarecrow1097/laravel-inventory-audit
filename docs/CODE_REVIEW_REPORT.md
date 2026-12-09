# Code Review and Architecture Report

## Scope and method

- Audited source revision: `3f5f40f328bb280b4adc0a204199883c3a449c3e`; application code is unchanged from upstream `a2e1147c59a6fbfd95651421868281e85b69738d`.
- Applied the installed Laravel architecture skill's responsibility, data-flow, and concrete-consequence checks. No style-only refactor or new abstraction is recommended.
- Optional `auditor:*` commands are unavailable. The finding below was checked against source and an isolated in-memory SQLite request.

## ARC-001 — Purchase batch writes are not atomic

- **Severity:** Medium
- **Status:** Confirmed
- **Affected path:** `POST /admin/purchase/store` → `PurchaseController::PurchaseStore`.
- **Evidence:** The controller uses the number of submitted category IDs as the loop bound, reads the other parallel arrays by the same index, and saves each `Purchase` immediately at `app/Http/Controllers/Pos/PurchaseController.php:78-98`. The loop is not wrapped in a transaction, and no complete-batch validation occurs before the first save.
- **Initial-probe correction:** The first audit probe used a missing `product_id`, which did not prove behavior with an otherwise valid batch. Before application changes, the strengthened probe created real supplier/category/unit/product fixtures and threw a simulated exception during the second purchase model save. The first valid row remained persisted (one row), confirming the same root cause with valid input.
- **Impact:** A failed request can leave a partially persisted batch while the caller receives an error, making retries or manual recovery ambiguous.
- **Suggested fix:** Validate every nested line and required field before writing, then persist the complete batch in a database transaction. Avoid parallel arrays if the form can submit a nested line structure, but do not perform an unrelated refactor.
- **Verification:** Test a valid multi-line request, malformed later line, and database failure. In each failure case, assert that the database contains none of the batch rows; confirm valid requests still create all lines.

## Additional architecture assessment

- No evidence supported a general claim that the project needs repositories, a service layer, or broad controller restructuring. The reported issue is a specific data-integrity failure with a reproduced consequence, not a style preference.
- The orphan-reference issue is recorded separately as `DB-001` in `docs/DATABASE_REPORT.md`; it is not counted again as a second architecture finding.
