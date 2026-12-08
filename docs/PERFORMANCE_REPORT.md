# Performance Audit Report

## Scope and method

- Audited source revision: `2ceca6cb09359e45029263cc2dfa8705fd39710d`; application source matches upstream baseline `d806c3444b6469ccf7a750ba59aa411c147f3d3a`.
- Applied the installed Laravel performance skill's call-path, query-amplification, and measurement checks.
- Optional `auditor:*` commands are unavailable; no such command was run. Workload measurements used only the temporary in-memory SQLite audit probe.

## PER-001 — Invoice approval performs four targeted reads per detail

- **Severity:** Medium
- **Status:** Confirmed
- **Affected path:** `POST /admin/approval/store/{id}` → `InvoiceController::ApprovalStore`.
- **Source evidence:** The preflight loop reads each invoice detail and its product at `app/Http/Controllers/Pos/InvoiceController.php:224-239`. A second loop inside the transaction repeats those reads at `app/Http/Controllers/Pos/InvoiceController.php:248-266`. Each detail therefore causes two `invoice_details` SELECTs and two `products` SELECTs across the two loops.
- **Initial measurement:** The first audit probe used an ordinary authenticated user and observed five requests each for one and ten detail/product pairs. It recorded medians of 1.937 ms, 2.632 ms, and 2.094 ms for one detail and 8.274 ms, 8.678 ms, and 8.322 ms for ten, with 4 or 40 targeted SELECTs. It did not assert resulting business state.
- **Strengthened original-code measurement:** Before application changes, the probe granted `approval.invoice.list`, asserted successful approval, invoice/detail status, and exact stock deductions. On Windows with PHP 8.3.36, Laravel 11.23.5, and in-memory SQLite, five requests were measured for each workload with one or ten detail/product pairs. The query log was flushed immediately before each POST and counted SELECTs against those two tables. The successful authorized run produced:

  | Details in request | Target SELECTs per request in each of 5 runs | Five-request median elapsed time |
  | ---: | --- | ---: |
  | 1 | 4, 4, 4, 4, 4 | 2.276 ms |
  | 10 | 40, 40, 40, 40, 40 | 8.818 ms |

- **Interpretation and limits:** The query count scaled exactly four reads per submitted detail in both original-code probes. The strengthened run verifies successful output and stock effects. Elapsed times include Laravel's test HTTP request path and in-memory SQLite; they are not representative production latency, and no production dataset or traffic was available. These remain baseline-only measurements.
- **Suggested fix:** Load the submitted detail and related product records in bounded `whereIn` queries, key them for reuse in both validation and update phases, and preserve the existing stock checks and transaction semantics. Validate that submitted detail IDs belong to the requested invoice.
- **Verification:** Re-run the same 1- and 10-detail workload and compare query counts, then test stock validation, detail ownership, invoice status, and rollback behavior. Evaluate latency only under a documented representative environment.

## Rejected performance candidates

- Missing indexes on business identifier columns were not promoted to a measured performance finding: the isolated local schema had no representative data, and no production query plan or workload was available.
- No general production latency conclusion is drawn from the millisecond test timings.
