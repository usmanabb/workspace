# DubaiTech Workspace Test Plan

> Test completion and phase readiness are tracked in `IMPLEMENTATION_ROADMAP.md`. This document defines test coverage and retains detailed results.

## Phase 4 Increment 1 results

- Checksummed migration apply, rollback and reapply passed on an isolated restored database.
- Exact-decimal addition, subtraction, multiplication, division and half-up rounding passed.
- UAE VAT calculation passed without floating-point arithmetic.
- Accountant/Admin permissions and the absence of default Sales/Engineer grants were verified.
- Exchange-rate Draft creation, approval, Approved-only dated lookup and immutable policy events passed.
- Migration created no exchange rates, transactions or balances.
- Full Phase 1–3 CLI regression suite passed after local migration.

## Phase 4 Increment 2 results

- Isolated migration apply, rollback and reapply passed for both Increment 2 migrations.
- Legacy supplier quotations were preserved without automatic approval.
- Submitter self-approval denial and second-user approval passed.
- Approved-source-only PO generation, duplicate prevention and immutable snapshots passed.
- Partial delivery, GRN numbering, over-receipt denial and full delivery passed.
- PO and GRN number reservations rolled back without gaps during failed/test transactions.
- Authenticated Procurement and two-Accountant browser workflows passed from supplier quote through closed PO.
- Direct PO-creator self-approval and cumulative over-receipt attempts returned HTTP 422.
- Full Phase 1–4 CLI regression suite, 119-file PHP lint and dependency security audit passed.

## Phase 4 Increment 3 results

- Both migrations passed isolated apply, rollback and reapply.
- Exact invoice net, VAT, gross and AED values passed without floating-point arithmetic.
- Cumulative order-quantity enforcement and unnumbered Draft behavior passed.
- Invoice and credit-note creator self-issue attempts returned HTTP 422.
- Sequential `INV-00001` and `CN-00001` issuance passed.
- Issued invoice and credit-note PDFs passed signature and SHA-256 verification.
- Authenticated two-Accountant browser workflow passed from Draft invoice through issued credit correction.
- Full Phase 1–4 regression suite, 134-file PHP lint and dependency audit passed.

## Testing objective

Protect existing business records and behaviour while the application is modularised. Tests must prove both functional success and absence of unauthorised disclosure. Business workflow tests run only against isolated databases whose names end in `_test`.

## Test environments

- **Local business copy:** read-only reconciliation and safe schema migration verification. No sample records.
- **Isolated local test database:** restored from the verified backup, given a temporary owner, exercised through HTTP, then deleted.
- **Staging:** production-like host configuration and current approved data copy; required before deployment.
- **Production:** post-deployment read-only smoke checks only, after explicit authorisation.

## Automated Phase 1 checks

With `DT_CONFIG_FILE` set to a private configuration:

```powershell
C:\xampp\php\php.exe tests\phase1.php
C:\xampp\php\php.exe bin\reconcile.php
C:\xampp\php\php.exe bin\migrate.php
```

`tests/phase1.php` checks secret externalisation, Apache deny rules, diagnostic-file removal, migration state, JSON validity, document totals, revision sequences, latest snapshots, relationships, unique document numbers and vendor payment integrity.

`tests/http-workflows.ps1` refuses databases without an `_test` suffix. It validates authentication, headers, core pages, customer create/update, quotation create/revise, vendor creation, supplier quotation, partial vendor payment, activity/follow-up, audit events and CSV export.

## Phase 1 results from 2026-12-16

- PHP lint: zero failures across application, Core, migration, test and CLI PHP files.
- Migration apply: passed.
- Second migration run: reported already applied.
- Migration rollback: passed.
- Migration reapply: passed.
- Phase 1 database checks: all passed.
- Authenticated HTTP workflow tests: all passed in an isolated database.
- CSP and Permissions Policy header checks: passed.
- Test database, temporary owner, credentials and test server: removed after validation.
- Real local business record counts: unchanged except for the new migration ledger row.

## Reconciliation assertions

### Record counts

Confirm customers 57, quotations 21, revisions 64, vendors 6, supplier quotations 5, vendor payments 0, calls 30, users 3 and activity events 189 unless an authorised business change has occurred after this baseline.

### Documents and money

- Every current and revision JSON payload decodes.
- Recalculated line, discount and VAT totals equal stored totals to the current application precision.
- Totals are grouped by document currency; currencies are never summed together.
- Quotation totals are labelled quoted value, never revenue.
- Supplier quotation totals are labelled quoted value, never expenditure.
- Unknown costs remain reported as unknown.

### Revision history

- Revision numbers begin at one and have no gaps.
- Current `revision_no` equals the latest snapshot.
- Current payload equals the latest snapshot.
- Every revision belongs to an existing quotation.

### Relationships

- All non-null creator, customer, vendor, quotation, payment and activity references resolve.
- Duplicate document numbers and duplicate nonblank references are reported.
- Unlinked and name-mismatched customer records are reported for human review.
- No automatic merge occurs.

## Required regression matrix

| Area | Required cases |
| --- | --- |
| Authentication | Valid/invalid login, rate limit, disabled user, password reset, session revocation, idle/absolute expiry |
| CSRF | Missing, wrong and expired token on every write route |
| Ownership | Owner access, creator edit, non-creator denial and direct POST denial |
| Customers | Create, update, concurrency conflict, linked quotation/call history |
| Customer quotations | Create, duplicate number denial, revise, concurrency conflict, snapshot, client-safe preview, profit protection |
| Supplier quotations | Create, duplicate per vendor denial, schedule dates, edit restrictions after payment |
| Vendor payments | Partial, exact, overpayment denial, future-date denial and void history |
| Calls | Create, filter, update, assign, due follow-up, CSV formula protection and export auth |
| Audit | Expected actor/action/before/after event; owner-only access |
| Security headers | CSP, HSTS on HTTPS, Permissions Policy, no `X-Powered-By` |
| Private files | Config, dumps, docs, migrations, tests, logs and scripts return 403/404 under Apache |

## Phase 2 permission tests

Build a matrix for Admin, Sales and Engineer/Technician across none, own, assigned, team and all scopes. Test list, count, search, detail, POST, export, PDF and attachment paths. Inspect response bodies to prove sensitive fields were not retrieved.

Current automated entry points:

```powershell
C:\xampp\php\php.exe tests\phase2.php
C:\xampp\php\php.exe tests\phase2-mfa.php
powershell -File tests\phase2-http.ps1 <Sales test parameters>
powershell -File tests\engineer-http.ps1 <Engineer test parameters>
```

## Phase 2 completion results from 2026-12-17

- PHP lint: zero failures.
- Both RBAC migrations applied; the assignment/MFA migration rolled back and reapplied on `dt_workspace_phase2_test`.
- Phase 1 reconciliation after RBAC migration: all passed.
- RBAC role mapping, sensitive permission, assigned/team record and SQL-scope checks: passed.
- Admin TOTP MFA challenge and authenticated end-to-end workflow: passed.
- MFA local QR generation, encrypted-secret, replay and one-use recovery-code tests: passed.
- Sales team-scope access plus unrelated direct-request denial: passed.
- Engineer assigned customer/activity access plus quotation, profit and supplier denial: passed.
- No-cost custom role: cost fields absent and forged cost POST values discarded.
- Live local business counts: unchanged; only the Phase 2 migration ledger/configuration tables were added.
- Composer locked-dependency audit: no known security advisories.
- PHP local router: internal, Composer and dependency files return 404.
- Browser screenshot capture was blocked by the unavailable browser-access host; retain a brief human visual check in release packaging.

## Phase 3 increment 1 results from 2026-12-17

- Verified pre-change code and SQL backups with SHA-256 hashes.
- Restored the SQL backup into an isolated database before migration.
- Applied, rolled back and reapplied migration `20261217_004_phase3_crm_sales_foundation`.
- Passed Phase 1, Phase 2, MFA and Phase 3 automated checks after reapplication.
- Reconciled 57/57 legacy customers to normalized organisations with zero unmapped records and zero source-projection mismatches.
- Confirmed the migration created 56 source contacts and 38 source locations, and fabricated zero opportunities and zero tasks.
- Passed Admin organisation/opportunity/task create and search workflows.
- Passed Sales team-scope and Engineer assigned-scope direct-request checks, including 403 responses for unrelated/commercial records.
- Verified a restricted Engineer task update preserves its hidden opportunity and organisation links.
- Confirmed all non-Composer PHP files parse and the local router still denies internal Composer files.
- Live local historical counts remain: 21 quotations, 64 revisions, 57 customers, 6 vendors, 5 supplier quotations, 0 vendor payments, 30 call reports and 3 users.

## Phase 3 increment 2 results from 2026-12-17

- Verified pre-change code and SQL backup hashes.
- Applied, rolled back and reapplied migration `20261217_005_phase3_relationships_timeline` on an isolated restored database.
- Detected exactly eight current review cases: three unlinked quotations, three unlinked calls and two quotation/customer name mismatches.
- Verified reconciliation refresh preserves recorded decisions.
- Passed additional contact, typed location, interaction and combined timeline HTTP workflows.
- Verified Sales receives 403 for reconciliation administration.
- Verified legacy source changes advance contact/location concurrency versions.
- All Phase 1, Phase 2, Phase 3 foundation and Phase 3 increment 2 checks pass.

## Phase 3 increment 3 results from 2026-12-17

- Verified the pre-change code and database backup hashes.
- Applied, rolled back and reapplied `20261217_006_catalogue_pricing_numbering` on an isolated restored database.
- Confirmed no categories, items or prices were fabricated and the next number is `#S00064`.
- Verified locked reservations are unique, skip occupied historical numbers and roll back without consuming a number.
- Passed Admin category, item, price-list and automatic-quotation workflows.
- Verified the quotation revision stores a catalogue snapshot, not a mutable live price.
- Passed Sales catalogue/price reads and 403 denials for all management routes.
- Passed every Phase 1, Phase 2, MFA, Phase 3 foundation and increment 2 regression suite.

Automated entry points:

```powershell
C:\xampp\php\php.exe tests\phase3-increment3.php
powershell -File tests\phase3-increment3-http.ps1 <isolated test parameters>
```

## Phase 3 increment 4 results from 2026-12-17

- Verified pre-change code and database restore points outside the web root.
- Locked Dompdf 3.1.6; required PHP extensions are available and Composer reports no known advisories.
- Applied, rolled back and reapplied `20261217_007_quotation_approvals_pdfs` on an isolated restored database.
- Confirmed all existing quotations remain grandfathered and no workflow/PDF business rows were fabricated.
- Passed Sales Draft/submission, different-Admin approval, retained PDF, Sent/Accepted and amendment workflows.
- Verified submitted and accepted revisions reject direct edits.
- Verified creators cannot approve their own quotation and denied attempts create no PDF.
- Verified PDF SHA-256, verification reference, idempotent generation and scoped download.
- Passed every earlier Phase 1–3 regression suite on a clean restore.

Automated entry points:

```powershell
C:\xampp\php\php.exe tests\phase3-increment4.php
powershell -File tests\phase3-increment4-http.ps1 <isolated test parameters>
```

## Phase 3 increment 5 results from 2026-12-17

- Verified pre-change code and database restore points outside the web root.
- Applied, rolled back and reapplied `20261217_008_sales_orders` on an isolated restored database.
- Confirmed the migration fabricates no orders and numbering begins at `SO-00001`.
- Passed Accepted-revision order generation and duplicate active-order denial.
- Verified the commercial snapshot is unchanged by cancellation and replacement.
- Passed linked replacement numbering and Draft-only Sales updates.
- Verified Admin-only Confirmed, In Progress, Completed and Cancelled transitions.
- Verified confirmed orders reject editing and lifecycle events are retained.
- Passed every earlier Phase 1–3 regression suite on a clean restore.

Automated entry points:

```powershell
C:\xampp\php\php.exe tests\phase3-increment5.php
powershell -File tests\phase3-increment5-http.ps1 <isolated test parameters>
```

## Phase 4 increment 4 results from 2026-12-18

- Created verified pre-change code and database restore points outside the web root.
- Restored the database to `dt_workspace_phase4_test` and applied, rolled back and reapplied `20261218_016_customer_receipts`.
- Confirmed the migration fabricates no receipts and the first permanent number remains `RCT-00001`.
- Passed Draft/post/reverse lifecycle, mandatory reference, future-date denial, same-currency and open-invoice controls.
- Passed partial payment, multi-invoice allocation, unapplied credit and receipt/invoice over-allocation denial.
- Verified Issued, Part-paid and Paid recalculation and full reversal back to Issued.
- Verified full credit notes release receipt allocations as unapplied customer credit while preserving Credited status.
- Verified receipt PDFs begin with a valid PDF signature and match their retained SHA-256 digest.
- Passed authenticated two-Accountant browser-level workflow including create, post, PDF, second-invoice allocation and reversal.
- Passed all Phase 1–4 CLI suites, linted 145 non-vendor PHP files and found no Composer security advisories.

Automated entry points:

```powershell
C:\xampp\php\php.exe tests\phase4-increment4.php
powershell -File tests\phase4-increment4-http.ps1 <isolated test parameters>
```

## Phase 4 increment 5 results from 2026-12-18

- Created and SHA-256-verified pre-change code/database restore points outside the web root.
- Restored the database to `dt_workspace_phase4_test`; applied, rolled back and reapplied both Increment 5 migrations.
- Confirmed migrations fabricate no vendor bills, supplier credits, payments, allocations or balances.
- Passed GRN overbilling denial, PO remaining-quantity checks, above-PO price denial, positive-rate VAT supplier-TRN enforcement, exact line VAT/AED calculations and document SHA-256 checks.
- Passed four-eyes `BILL-00001`, `VCN-00001` and `VPM-00001` posting and transactional rollback checks.
- Passed partial/multi-bill allocation, unapplied supplier advance, supplier-credit carry-forward and payment reversal checks.
- Verified Procurement bill preparation/submission and direct denial for bill posting and supplier payment details.
- Passed authenticated two-Accountant posting, evidence download, payment allocation and reversal workflow.
- Passed every Phase 1–4 CLI suite, complete PHP lint and Composer advisory audit.

Automated entry points:

```powershell
C:\xampp\php\php.exe tests\phase4-increment5.php
powershell -File tests\phase4-increment5-http.ps1 <isolated test parameters>
```

## Phase 4 Increment 6 verification

- Applied, rolled back and reapplied migration 019 on the isolated database.
- Passed Phase 1–4 CLI suites. Increment 6 covers amount calculations, evidence hashes, posting separation, reimbursement and credit reversals, advance settlement and overdue handling.
- Passed authenticated HTTP checks for Admin MFA, claimant privacy, expense submission and approval, Accountant posting, evidence download, reimbursement posting and the approved advance payment form.
- Local login responded with HTTP 200 after migration.

## Backup and restore test

1. Create a transaction-consistent dump outside the web root.
2. Record file size and SHA-256.
3. Restore to a uniquely named temporary database.
4. Run reconciliation against the restored database.
5. Compare counts, totals, references and relationships with the source.
6. Remove only the verified temporary database.

The Phase 1 backup passed this process. A backup is not considered valid until its restore has been tested.

## Release acceptance

- All automated checks pass.
- No unexplained data reconciliation difference.
- No unauthorised role or scope access.
- Rollback is tested against staging.
- Production capability and backup checklists are signed off.
- Deployment is explicitly authorised.
