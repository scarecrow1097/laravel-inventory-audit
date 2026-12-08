# Security Audit Report

## Scope and method

- Audited source revision: `2ceca6cb09359e45029263cc2dfa8705fd39710d`; application source remains unchanged from upstream `d806c3444b6469ccf7a750ba59aa411c147f3d3a`.
- Local source and route behavior only. The author's live site was not tested.
- Applied the installed Laravel security skill's authorization, authentication, and sensitive-data checks. The optional `auditor:*` Artisan commands are not installed (`php artisan list --raw` showed no such commands); no such command was run or represented as a result.
- Reproductions used the temporary audit probe and in-memory SQLite. No application code or dependencies were changed.

## SEC-001 — Authenticated-only routes permit role escalation and inventory mutations

- **Severity:** High
- **Status:** Confirmed
- **Evidence:** Public registration is exposed to guests in `routes/auth.php:14-18`; `RegisteredUserController::store` creates and logs in the new user at `app/Http/Controllers/Auth/RegisteredUserController.php:30-48`. The role creation route is `routes/web.php:265-273`, and the handler accepts a caller-selected role name at `app/Http/Controllers/RoleController.php:47-58`. Administrator creation accepts a caller-selected role and calls `syncRoles` at `app/Http/Controllers/AdminController.php:58-84`; administrator updates also call `syncRoles` at `app/Http/Controllers/AdminController.php:116-171`. The `Super Admin` role bypasses every Gate ability in `app/Providers/AppServiceProvider.php:24-28`.
- **Route context:** `php artisan route:list --json` reported only `{web, auth}` for `roles.store`, `admin.store`, `admin.update`, `approval.store`, and `purchase.store`; no role/permission middleware is applied to those mutation routes. Their declarations are in `routes/web.php:45-47,149,182,267`.
- **Reproduced behavior:** In-memory SQLite test `test_public_registration_can_be_followed_by_super_admin_creation` registered a new user, then used that session to create a `Super Admin` role and create an account assigned that role. Separate probes confirmed a user without invoice permissions can submit `approval.store` and change invoice status and product stock, and can write through `purchase.store`. The strengthened performance probe separately grants `approval.invoice.list` and confirms the business effects for an explicitly authorized user.
- **Impact:** Any visitor able to register can obtain a privileged account, then use the global Gate bypass. Even without that chain, ordinary authenticated accounts can perform sensitive invoice and purchase mutations.
- **Suggested fix:** Enforce authorization in middleware, policies, or controller authorization for every sensitive mutation. Restrict role creation and role assignment to a separately authorized administrator; make public registration assign only a least-privilege role. Keep server-side checks even when UI links are hidden.
- **Verification:** Add negative feature tests for a newly registered/ordinary user against role creation, administrator role assignment, invoice approval, and purchase creation; assert forbidden responses and no database changes. Add positive tests for the intended authorized role.

## SEC-002 — Invoice deletion is a destructive GET endpoint

- **Severity:** Medium
- **Status:** Confirmed
- **Evidence:** `routes/web.php:176` declares `GET /admin/invoice/delete/{id}`. The route has only `web, auth` middleware. `InvoiceController::InvoiceDelete` deletes the invoice and then its details and payment records at `app/Http/Controllers/Pos/InvoiceController.php:194-205`.
- **Reproduced behavior:** The in-memory probe authenticated a user with no invoice permission, sent a GET request to the deletion route, and confirmed the invoice row was removed.
- **Impact:** GET requests are expected to be safe and may be initiated by links, previews, or cross-site top-level navigation. A logged-in user's browser may therefore initiate destructive work without a deliberate form submission. Cross-site exploitability depends on browser and cookie configuration and was not separately browser-tested.
- **Suggested fix:** Change the endpoint to a CSRF-protected `DELETE` or `POST` action, and enforce invoice-delete authorization independently.
- **Verification:** Test that GET no longer mutates data, that a valid authorized state-changing request deletes the invoice and associated records, and that unauthorized requests leave them unchanged.

## SEC-003 — Login page contains prefilled credential-like values

- **Severity:** Medium if valid; otherwise informational
- **Status:** Suspected (validity not established)
- **Evidence:** The public login form has non-empty email and password `value` attributes in `resources/views/auth/login.blade.php:51-59`. The values are intentionally omitted from this report.
- **Impact and uncertainty:** Anyone who can load the page can inspect the values. Whether they authenticate to any account, including a seeded account, was not established; no working credential is claimed.
- **Suggested fix:** Remove credential-like values from the template. If either value is a working credential, rotate it and remove it from any distributed source or history as appropriate.
- **Verification:** Inspect the rendered local page without disclosing the values, confirm fields are empty by default, and verify any associated account credentials have been rotated.

## Rejected or separate observations

- The purchase-approval route was checked as a possible authorization gap. `route:list` shows `permission:approval.purchase.approve` and `permission:approval.purchase.list`; an ordinary test user received 403. It is not reported as an authorization bypass.
- Composer and npm advisory counts are setup-time dependency warnings documented separately in `docs/BASELINE.md`; advisory presence alone does not demonstrate an exploitable application defect.
- The login-form values are not counted as a confirmed credential exposure because their validity is unknown.
