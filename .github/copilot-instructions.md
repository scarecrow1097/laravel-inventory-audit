# Audit assignment instructions

- Treat the application as an original baseline. Audit it read-only before any fixes. Do not edit application code, migrations, tests, configuration, or dependency manifests/lockfiles unless the user separately authorizes a specific fix.
- Report each finding with the exact file and line(s), relevant route/caller/context, and concrete evidence. Distinguish observed facts from inference; state uncertainty and impact limits.
- Verify AI-generated claims against the source, runtime behavior, dependency data, and relevant framework conventions. Check alternative explanations and likely false positives before reporting.
- For performance or other measurable claims, capture comparable, reproducible baseline and after measurements where applicable. Name the environment, workload, and measurement method. Never invent numbers; if a change is not authorized, do not manufacture an after measurement.
- Do not add unrelated features, refactor for style, or expand the scope of an audit into implementation work.
- Keep all verification local. Use only isolated test data and this project's local SQLite database or in-memory SQLite. Do not connect to production or shared databases, use real customer data, or publish source/results externally.
- Preserve the baseline; never run destructive database or filesystem commands against application or user data. Do not run migrations/seeding except against the disposable local project database.
- Keep `.env`, credentials, `vendor/`, `node_modules/`, generated build output, and local databases out of commits. Never record secret values in reports.
- The installed audit skills refer to optional `auditor:*` Artisan commands that are not installed in this repository. Confirm command availability before invoking one; do not install dependencies or treat a missing command as a clean audit result.
