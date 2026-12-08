# Database Audit Report

## Scope and method

- Audited source revision: `2ceca6cb09359e45029263cc2dfa8705fd39710d`; application migrations and code match the upstream baseline `d806c3444b6469ccf7a750ba59aa411c147f3d3a`.
- Applied the installed Laravel database skill's migration, relationship, constraint, and local-schema checks. Optional `auditor:*` schema commands are unavailable and were not run.
- SQLite migration support was established during setup: project migrations and seeding completed against the project's isolated SQLite database. This finding was reproduced separately with in-memory SQLite.

## DB-001 — Purchase references accept nonexistent related IDs

- **Severity:** Medium
- **Status:** Confirmed
- **Evidence:** `purchases.supplier_id`, `category_id`, and `product_id` are plain integer columns with no declared foreign keys in `database/migrations/2024_10_14_153207_create_purchases_table.php:16-18`. The write handler copies request IDs directly into those columns and saves each row at `app/Http/Controllers/Pos/PurchaseController.php:78-98`, without validating that the referenced records exist. `Purchase::product()` declares a conventional belongs-to relation at `app/Models/Purchase.php:26-28`.
- **Reproduced behavior:** A local in-memory SQLite POST to `/admin/purchase/store` with nonexistent supplier, category, and product IDs returned a redirect (302) and persisted all three IDs. Reading the purchase's product relation returned `null`; attempting protected purchase approval as the probe user returned 403. This confirms write-time acceptance, not an unauthorized approval path.
- **Impact:** The database accepts orphaned purchase rows, so joins and relationship-based workflows cannot reliably resolve the referenced entities. The purchase-approval route was protected by permission middleware and returned 403 for the ordinary probe user; this audit does not claim that an unauthorized user can trigger an approval failure from the orphan.
- **Suggested fix:** Validate all submitted references with `exists` rules and add appropriate foreign-key constraints after checking/backfilling any existing orphan data. Choose deliberate delete/null behavior based on domain requirements.
- **Verification:** Add an isolated database test that rejects missing supplier/category/product IDs, verifies no row is written, and tests valid relationships and the intended delete behavior. Check for existing orphan rows before deploying constraints.

## Rejected database candidates

- No standalone missing-index finding is established. Although several domain ID columns lack explicit secondary indexes, the local data set is empty and no representative query-plan or growth-based measurement was available. Do not infer a production performance impact from schema shape alone.
- The schema includes other plain integer references, including `invoice_details.invoice_id`, `category_id`, and `product_id` at `database/migrations/2024_10_15_194817_create_invoice_details_table.php:17`, and `payments.invoice_id` and `customer_id` at `database/migrations/2024_10_15_194914_create_payments_table.php:16-17`. They merit the same integrity review, but only the purchase write path was directly reproduced in this audit.
