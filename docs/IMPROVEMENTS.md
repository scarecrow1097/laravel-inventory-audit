# Audit Findings: Fixes and Verification

## Baseline preservation

The original reports in `SECURITY_REPORT.md`, `PERFORMANCE_REPORT.md`,
`DATABASE_REPORT.md`, `CODE_REVIEW_REPORT.md`, `TESTING_REPORT.md`, and
`AUDIT_SUMMARY.md` remain historical evidence for the original application;
they have not been overwritten with post-fix claims.

- Original application commit: `a2e1147c59a6fbfd95651421868281e85b69738d`
- Initial audit reports and probe: `d25354ab09392e76cebfdacd91c82da865697fd8`
- Strengthened original-code evidence: `737f208ab88559b1e91a2389bed81ce300bd40ad`
- The audit-only probe remains available in Git history at the strengthened-evidence commit. The active suite now asserts correct behavior.

## Finding-by-finding record

### SEC-001 — Authorization on sensitive mutations

- **Baseline evidence:** The original route/controller review found sensitive role, administrator, purchase, and invoice mutations available without permission middleware. The original probes demonstrated role escalation and unauthorized purchase/invoice mutations; see `SECURITY_REPORT.md` and `AUDIT_SUMMARY.md`.
- **Root cause and impact:** Route authentication alone did not authorize sensitive operations. A caller could grant privileged roles or change inventory and invoice state without the required business permission.
- **Fix commit:** `aeae3f9dea74cc57963e84b8e4716bd4c9f31daf` (`Enforce authorization on sensitive mutations`).
- **Implementation evidence:** Permission middleware now protects the affected controllers, including role and administrator mutations ([RoleController.php](../app/Http/Controllers/RoleController.php):18-24, [AdminController.php](../app/Http/Controllers/AdminController.php):32-38, [PurchaseController.php](../app/Http/Controllers/Pos/PurchaseController.php):24-36, and [InvoiceController.php](../app/Http/Controllers/Pos/InvoiceController.php):37-43). Non-Super Admins cannot create/rename/delete the reserved role, assign roles with permissions they lack, or grant permissions they do not hold ([RoleController.php](../app/Http/Controllers/RoleController.php):58, 130-131, 177; [AdminController.php](../app/Http/Controllers/AdminController.php):345-359; [RolePermissionController.php](../app/Http/Controllers/RolePermissionController.php):164-176). Permission-definition changes are restricted to Super Admin ([PermissionController.php](../app/Http/Controllers/Pos/PermissionController.php):24).
- **After verification:** `AuthorizationRegressionTest` denies ordinary users at the affected mutation routes, verifies role/permission escalation is rejected, and verifies permitted users can create purchases and approve invoices. The final full suite passed.
- **Limitations:** No live site was tested. Existing users need the appropriate existing permissions configured for their intended duties.

### SEC-002 — Invoice deletion method, authorization, and CSRF

- **Baseline evidence:** The original route was `GET /admin/invoice/delete/{id}` and a local authenticated GET probe deleted an invoice; see `SECURITY_REPORT.md`.
- **Root cause and impact:** A destructive action was exposed as a safe-method link and lacked independent delete authorization.
- **Fix commit:** `7f7d73ab5e8b011ff2beb8509be6f3d5bf63a3e5` (`Use authorized CSRF-protected invoice deletion`).
- **Implementation evidence:** The route is now `DELETE` and has `permission:invoice.delete` middleware ([web.php](../routes/web.php):176; [InvoiceController.php](../app/Http/Controllers/Pos/InvoiceController.php):43, 195). The pending-invoice form sends CSRF and method-spoofing fields ([invoice_pending_list.blade.php](../resources/views/backend/invoice/invoice_pending_list.blade.php):77-79); `invoice.delete` is added by a migration ([2026_12_08_200000_add_invoice_delete_permission.php](../database/migrations/2026_12_08_200000_add_invoice_delete_permission.php):14).
- **After verification:** The feature tests show GET returns 405, an ordinary user's DELETE is forbidden, and an explicitly permitted DELETE succeeds. In a separate local HTTP run against disposable SQLite, a token-valid unauthorized DELETE returned 403, an authorized DELETE without a token returned 419, and an authorized token-valid DELETE succeeded and removed the invoice. The HTTP run used real session and CSRF middleware; no PHPUnit CSRF pass is claimed because Laravel disables that middleware during tests.
- **Limitations:** The local working database was not migrated. Run the new permission migration in a controlled deployment and grant `invoice.delete` to intended non-Super-Admin roles.

### ARC-001 — Atomic purchase batches

- **Baseline evidence:** The original write loop saved each purchase line immediately without validating the whole batch or using a transaction. The strengthened original-code probe used valid supplier/category/product fixtures and injected an exception on the second save; the first row remained. See `CODE_REVIEW_REPORT.md` and the audit-only probe in Git history.
- **Root cause and impact:** A later validation or persistence failure could leave a partial batch, creating ambiguous retry and recovery behavior.
- **Fix commit:** `6a7c5f0d057e498764c673b8aeec29b8d8780442` (`Make purchase batches atomic`).
- **Implementation evidence:** The handler validates array shapes and line indexes before writes and wraps all purchase saves in a transaction ([PurchaseController.php](../app/Http/Controllers/Pos/PurchaseController.php):65-160).
- **After verification:** `PurchaseWorkflowRegressionTest::test_second_save_failure_rolls_back_the_entire_valid_batch` injects the second-save exception with otherwise valid input and asserts zero purchase rows remain. Valid multi-line submission and malformed batches are also tested. The final suite passed.
- **Limitations:** The failure is simulated through an Eloquent model event; no external storage or production database was involved.

### DB-001 — Purchase reference integrity

- **Baseline evidence:** The original handler accepted nonexistent supplier, category, and product IDs and persisted them; the product relationship then resolved to `null`. The original purchase migration declared plain integer references without foreign keys. See `DATABASE_REPORT.md`.
- **Root cause and impact:** Application validation and schema constraints did not enforce that purchase references existed or that the selected product belonged to the submitted supplier and category.
- **Fix commit:** `e737a40158359f28fc1975ed58dc8024e7712758` (`Validate purchase references and add foreign keys`).
- **Implementation evidence:** The handler batch-loads references, checks existence and product/supplier/category consistency, then writes transactionally ([PurchaseController.php](../app/Http/Controllers/Pos/PurchaseController.php):126-160). The migration adds foreign keys to suppliers, categories, and products with `RESTRICT ON DELETE` ([2026_12_08_210000_add_purchase_foreign_keys.php](../database/migrations/2026_12_08_210000_add_purchase_foreign_keys.php):15-29).
- **After verification:** Regression tests reject missing and mismatched references, allow valid relationships, and prove that referenced supplier/category/product rows cannot be deleted. The migration and foreign-key behavior were exercised on disposable/in-memory SQLite.
- **Limitations:** The working `database/audit.sqlite` was not migrated or cleaned. A read-only check before adding the constraints found no purchase orphans or product/reference mismatches in that local database, but deployment data must be checked independently; the migration will fail if existing rows violate the constraints. The migration was not exercised on MySQL. Rollback drops the constraints but intentionally does not narrow the widened integer columns.

### PER-001 — Invoice approval query amplification and stock correctness

- **Baseline evidence:** The original implementation queried each invoice detail and product in a preflight loop, then queried them again in the update loop ([original InvoiceController.php](../app/Http/Controllers/Pos/InvoiceController.php):224-266 at the baseline revision). The authorized original-code probe asserted successful approval and stock effects. It observed four targeted SELECTs per line: 4 for one line and 40 for ten; five-request medians were 2.276 ms and 8.818 ms respectively. The historical method and measurements are retained in `PERFORMANCE_REPORT.md`.
- **Root cause and impact:** Per-line detail/product lookups amplified database reads as invoice line count grew. Separate per-line stock checks also did not account for aggregate demand when a product appeared more than once.
- **Fix commit:** `8f14a100e5ec483f2f2114f27820c6a8a2c2464d` (`Batch invoice approval stock updates`); `12e4bd36c3072df1932d8b38b038634e4db31426` refines the regression assertion to verify constant query scaling without pinning a specific query count.
- **Implementation evidence:** `ApprovalStore` locks the requested invoice, scopes all details to that invoice, loads details and products in bounded queries, aggregates demand by product, checks stock before writing, and updates details/products/invoice transactionally ([InvoiceController.php](../app/Http/Controllers/Pos/InvoiceController.php):225-305). It rejects mismatched detail IDs/quantities and already-approved invoices. The test covers repeated products, insufficient aggregate stock, foreign invoice detail IDs, tampered quantities, and repeat approval ([InvoiceApprovalRegressionTest.php](../tests/Feature/InvoiceApprovalRegressionTest.php):15-69).
- **After verification:** On Windows with PHP 8.3.36, Laravel 11.23.5, and in-memory SQLite, the same authorized five-request workloads measured **2, 2, 2, 2, 2** targeted SELECTs for both one and ten lines. The isolated regression-test run reported medians of **2.375 ms** (one line) and **5.567 ms** (ten lines). A full-suite run retained the same query counts but reported 2.247 ms and 7.987 ms; this variation demonstrates that local request timings are noisy. The consistent query-count reduction is verified; no production latency or speedup claim is made.
- **Measurement method and limits:** The measurement user has `approval.invoice.list`; each workload creates isolated invoice/product fixtures, flushes the query log immediately before each POST, counts SELECTs from `invoice_details` and `products`, and asserts successful response, invoice/detail status, and exact stock. Five requests are run per workload. The synthetic SQLite results are not representative of production concurrency or latency. `lockForUpdate` concurrency behavior was not tested against MySQL.

## Test and audit workflow results

- Initial five-fix suite before the review follow-up: **41 tests passed, 297 assertions**, with in-memory SQLite.
- Focused purchase and invoice regression suites pass; active regression tests assert corrected behavior rather than preserving the vulnerabilities.
- PHP syntax checks passed for all changed controllers, migrations, and feature tests. `node --check public/backend/assets/js/code.js` and `git diff --check` passed.
- Focused Laravel Pint check passed for the new invoice regression test. Repository-wide `pint --test` reported 34 style issues across 91 files; no broad auto-format was run.
- All five installed audit skills (security, performance, database, architecture, and testing) were reapplied manually. `php artisan list --raw` confirmed the optional `auditor:*` commands are unavailable; none were run or treated as a clean audit.
- No dependencies or lockfiles changed. The setup-time Composer/npm advisory counts in `BASELINE.md` remain separate dependency warnings; no post-fix dependency scan or update was performed.

## Remaining limitations and out-of-scope observations

- `SEC-003` in the historical security report remains suspected: the login template contains credential-like prefilled values, but their validity was not established. It was outside the five authorized fixes and is not represented as a confirmed credential exposure.
- Other integer references in invoice/payment schema were noted in the historical database report but were outside the purchase-reference fix.
- The new purchase and invoice-delete migrations have not been applied to the ignored working SQLite database. Deployment must review existing data, run migrations in the intended environment, and assign permissions deliberately.
- No external site, production database, production-like dataset, or production performance workload was used.

## Review follow-up: reproducible setup, test isolation, and restricted deletes

### Reproducible local setup

- Updated `README.md` to identify and link the upstream project for attribution without instructing readers to clone it for the audited fixes.
- Added Windows/PowerShell setup instructions using `composer install`, `npm.cmd ci`, SQLite, migrations, and the locked dependency manifests.
- Added `app:provision-super-admin`, an Artisan-only command that requires `APP_ENV=local`, prompts for identity fields, uses hidden password prompts, refuses if a Super Admin already exists, hashes the password, assigns the role transactionally, and marks the locally provisioned account verified. It does not expose an HTTP setup route or contain default credentials.
- Linked the historical audit reports, skills source/license record, and this improvements report from the README.
- **Disposable setup verification:** On Windows with PHP 8.3.36 and Laravel 11.23.5, all migrations (including both audit migrations) ran successfully from a clean, separate SQLite file. The provisioning command was executed with scripted interactive answers against that database. A real local HTTP login using the created account, session cookie, and CSRF token reached `/dashboard` with HTTP 200. The temporary account password was generated for this verification and was not recorded. The temporary database and verification helper were removed.
- **Interactive prompt limitation:** The command's password uses Symfony's hidden `secret` prompt, and the command workflow is covered by feature tests. Direct keyboard/password-mask behavior was not manually exercised in a terminal.

### Safe PHPUnit defaults

- Replaced the PHPUnit MySQL target with SQLite `:memory:` settings and added a `Tests\TestCase::createApplication()` override that forces those settings before Laravel boots. A runtime guard fails if any test application is not using in-memory SQLite.
- Intentionally ran the focused regression tests while the parent process specified `DB_CONNECTION=mysql` and `DB_DATABASE=laravel_inventory_management`. The restricted-delete and provisioning/login test files passed after the early override was added; no MySQL connection was used. This confirms those unsafe inherited variables cannot direct the test application to the development database.
- MySQL migration/runtime behavior remains untested and is not implied by SQLite results.

### Graceful handling of restricted purchase-reference deletion

- Product, supplier, and category delete handlers now translate recognized foreign-key constraint violations into an error notification explaining that existing purchase records reference the resource. Other `QueryException`s are rethrown; the foreign keys and purchase data remain unchanged.
- Added an HTTP regression using a user granted all three delete permissions. It verifies all three endpoints explain the restriction and that the purchase, product, supplier, and category rows remain present. The test passed with **13 assertions** on in-memory SQLite.

### Follow-up checks

- Provisioning-command feature tests, including non-local refusal and login/dashboard access, passed: **2 tests, 19 assertions**.
- Final full suite after this follow-up: **44 tests passed, 329 assertions**. It was run once with inherited `DB_CONNECTION=mysql` and `DB_DATABASE=laravel_inventory_management`; the early test-app override kept execution on in-memory SQLite, and the runtime guard passed.
- Focused Pint and PHP syntax checks passed for the new setup command, database exception helper, regression tests, and test bootstrap. `git diff --check` passed.
- No dependencies or lockfiles changed. No changes were made to the working `database/audit.sqlite`; MySQL remains untested.

## Publishing cleanup

- The submission history was rewritten in a separate local clone with `git-filter-repo` to remove the two credential-like login-form prefill literals from every reachable historical blob. The login form now has no hardcoded email fallback or password value. No login was attempted against the upstream or any live site.
- The individual audit and fix commits, upstream attribution, and skill license files are retained. Historical report references were updated to the rewritten commit IDs. The original upstream baseline observed before cleanup was `d806c3444b6469ccf7a750ba59aa411c147f3d3a`; the corresponding published baseline is `a2e1147c59a6fbfd95651421868281e85b69738d`.
- Only the publishing clone was changed; the original checkout remains at `cbed8bb9b4ad97515e25c995ef30acb4ad300d18`. Temporary scrub expressions and portable tooling are outside the repository and will not be published.
