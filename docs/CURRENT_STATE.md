# DubaiTech Workspace Current State

> Delivery status is maintained only in `IMPLEMENTATION_ROADMAP.md`. This document describes the technical and data baseline and may contain historical snapshots.

## Decision summary

The application is a functioning internal quotation, CRM, sales-order and procurement workspace. It can continue operating while it is modularised incrementally; a rewrite is neither required nor recommended. Phase 1 and Phase 2 are complete locally, and all five planned Phase 3 implementation increments are complete locally. Current exit items and production readiness are maintained in `IMPLEMENTATION_ROADMAP.md`.

This assessment covers the local copy and the supplied database only. Production was not accessed or changed.

## Runtime and dependencies

- PHP 8.2 with PDO MySQL, sessions, JSON, OpenSSL and mbstring.
- MySQL/MariaDB through local XAMPP.
- Server-rendered PHP pages with vanilla JavaScript and CSS.
- Composer-managed TOTP/QR dependencies are locked; pinned Tabler assets are served locally. There is no Node runtime dependency.
- Browser print is used for customer quotation PDF output.
- Application timezone is `Asia/Dubai`.
- Local application URL is `http://127.0.0.1:8096/`.
- Local credentials are supplied by `DT_CONFIG_FILE` from a private directory outside the web root.

## Existing functional modules

- Authentication, owner/staff accounts, session expiry and login throttling.
- Customer quotations with revisions, duplication, status, internal costs and profitability.
- Customers and leads with contact details, stage, requirements and activity history.
- Vendors with default commercial terms.
- Supplier quotations, payment schedules, partial payments and payment void history.
- Daily call reports, outcomes, follow-ups, filters, printing and CSV export.
- Owner activity history and basic user administration.
- Overview dashboard for follow-ups and supplier payment schedules.

## Route inventory

All routes require authentication through `lib.php` unless noted. Server-side ownership checks apply to existing edit actions.

| Route | Methods | Current responsibility | Access |
| --- | --- | --- | --- |
| `login.php` | GET, POST | Sign-in and rate limiting | Public |
| `logout.php` | POST | End session | Authenticated |
| `install.php` | GET, POST | Legacy schema/owner setup | Disabled unless `DT_ALLOW_WEB_INSTALL=true` |
| `workspace.php` | GET | Operational overview | Authenticated |
| `index.php` | GET | Customer quotation list and search | Authenticated |
| `edit.php` | GET | Customer quotation editor | Creator or owner for edits |
| `save.php` | POST | Validate and save customer quotation/revision | Creator or owner for edits |
| `view.php` | GET | Customer-facing quotation preview/print | Authenticated |
| `revisions.php` | GET | Read-only quotation revision history | Authenticated |
| `profit.php` | GET | Internal quotation profitability | Creator or owner |
| `customers.php` | GET | Customer/lead register | Authenticated |
| `customer-view.php` | GET | Customer profile and linked history | Authenticated |
| `customer-edit.php` | GET, POST | Create/update customer/lead | Creator or owner for edits |
| `vendors.php` | GET | Vendor register | Authenticated |
| `vendor-edit.php` | GET, POST | Create/update vendor | Authenticated; vendor ownership is not yet modelled |
| `vendor-quotes.php` | GET | Supplier quotation list | Authenticated |
| `vendor-quote-edit.php` | GET | Supplier quotation editor | Creator or owner for edits |
| `vendor-quote-save.php` | POST | Save supplier quotation | Creator or owner for edits |
| `vendor-quote-view.php` | GET | Supplier quote, schedule and payment history | Authenticated |
| `vendor-payment.php` | POST | Record or void supplier payment records | Quote creator or owner |
| `calls.php` | GET | Call reports, filters, print and CSV export | Authenticated |
| `call-edit.php` | GET, POST | Create/update call and follow-up | Creator or owner for edits |
| `call-assign.php` | POST | Change legacy call creator | Owner |
| `users.php` | GET, POST | Create, reset, enable and disable staff | Owner |
| `profile.php` | GET, POST | Change own password | Authenticated |
| `activity.php` | GET | Read-only change history | Owner |
| `teams.php` | GET, POST | Team creation and membership | Admin permission |
| `assignments.php` | GET, POST | Customer, activity and quotation assignments | Admin permission |
| `notifications.php` | GET, POST | Personal notification centre | Authenticated and permitted |
| `mfa-setup.php` | GET, POST | Administrator TOTP enrollment/recovery codes | Admin role |
| `mfa-challenge.php` | GET, POST | Second-factor sign-in challenge | Password-authenticated pending session |
| `mfa-admin.php` | GET, POST | Second-admin MFA recovery | User administration permission |

`auth.php`, `advanced.php`, `business.php` and `lib.php` are included libraries, not intended routes. `default.php`, the README, SQL files, documentation, scripts, tests and internal application folders are denied by Apache rules.

## Database baseline

| Table | Records | Current purpose |
| --- | ---: | --- |
| `auth_users` | 3 | User accounts and current owner/staff roles |
| `auth_attempts` | Variable | Login rate-limit windows |
| `auth_setup` | 1 | Initial setup lock row |
| `customers` | 57 | Organisation/lead and one primary contact snapshot |
| `quotations` | 21 | Current customer quotation header and JSON payload |
| `quotation_revisions` | 64 | Immutable historical quotation JSON snapshots |
| `vendors` | 6 | Vendor register and JSON commercial terms |
| `vendor_quotes` | 5 | Current supplier quote header and JSON payload |
| `vendor_payments` | 0 | Supplier payment/void history |
| `call_reports` | 30 | Calls, activities and follow-ups |
| `activity_log` | 189 | Customer, quotation and call change events |
| `schema_migrations` | 3 | Versioned migration checksums and batches |

Phase 2 also adds `roles`, `permissions`, `role_permissions`, `user_roles`, `teams`, `team_members`, `auth_user_mfa`, `auth_recovery_codes` and `notifications`, plus nullable assignment columns on customers, activities and customer quotations. These do not alter baseline business records.

Phase 3 increments 1 and 2 add `crm_organizations`, `crm_contacts`, `crm_locations`, `crm_interactions`, `crm_reconciliation_cases`, `sales_opportunity_stages`, `sales_opportunities`, `sales_opportunity_stage_history` and `crm_tasks`. All 57 legacy customers map one-to-one to organisations; the source projection currently has zero unmapped records and zero mismatches. No opportunities, tasks or interactions were fabricated during migration. Eight historical relationship cases await explicit administrator review.

Phase 3 increment 3 adds `catalog_categories`, `catalog_items`, `sales_price_lists`, `sales_price_list_items`, `document_number_sequences` and `document_numbers`. No catalogue or price business data was inferred. New customer quotations may use catalogue snapshots and receive a transactional automatic number; manual entry remains supported.

Phase 3 increment 4 adds `quotation_workflows`, `quotation_workflow_events` and `quotation_pdfs`. Existing quotations remain grandfathered. New or revised quotations require a different Administrator's approval before Sent or Accepted, approved revisions retain a verified server-generated PDF, and terminal revisions can change only through a new audited amendment.

Phase 3 increment 5 adds `sales_orders` and `sales_order_events`. Orders are generated only from a current Accepted revision with an approved PDF, retain a permanent commercial snapshot, and have no inventory, delivery, invoicing or accounting effects. The local database intentionally begins with zero orders and next number `SO-00001`.

The current schema mixes relational headers with JSON/LONGTEXT document bodies. This is appropriate for immutable document snapshots but limits reporting and relational enforcement for current operational data.

## Existing reusable controls

- PDO prepared statements with emulated prepares disabled.
- Password hashing through PHP `password_hash` and `password_verify`.
- Session ID regeneration on login.
- Thirty-minute idle and twelve-hour absolute session expiry.
- Session revocation through `session_version`.
- CSRF tokens on state-changing forms.
- Per-user/IP login throttling.
- Output encoding through the shared `h()` helper.
- Creator/owner edit checks on quotations, supplier quotations, calls and customers.
- Optimistic concurrency on customer and quotation updates.
- Database transactions around multi-record changes.
- Quotation snapshots, revision numbering and activity logs.
- CSV formula-injection mitigation for call exports.
- Server-side validation for dates, totals, identifiers and allowed states.

## Phase 1 security changes

- Removed the database password from the repository.
- Moved the supplied full business database dump to `C:\Projects\dt-workspace-private\imports`, outside the web root, with checksum verification.
- Added environment and external private-file configuration.
- Added local least-privilege database credentials outside the web root.
- Blocked SQL, logs, Markdown, scripts, configuration and internal folders through Apache rules.
- Disabled the web installer by default.
- Added Content Security Policy, Permissions Policy, HSTS when HTTPS is active, COOP and related headers.
- Removed inline event handlers so the CSP does not need `unsafe-inline` for executable scripts.
- Added external error logging and suppressed display of PHP errors.
- Removed the temporary diagnostic endpoint.
- Added `.gitignore` protection for database dumps, credentials, logs and generated reports.

## Data reconciliation result

The 2026-12-16 reconciliation produced the following results without changing records:

- All 21 customer quotation payloads and all 5 supplier quotation payloads are valid JSON.
- Stored customer quotation totals reconcile to AED 2,974,017.43. This is quoted value, not earned revenue.
- Stored supplier quotation totals reconcile to AED 194,621.70. This is quoted value, not expenditure.
- All 64 revision totals reconcile, revision sequences are continuous, and the latest snapshots match current quotations.
- No missing creator, customer, vendor, quotation, payment or activity relationships were detected.
- No duplicate customer quotation numbers, nonblank customer references or supplier numbers per vendor were detected.
- There are no active or voided vendor payments in the baseline.

Human reconciliation is required for these legacy links:

- Unlinked quotation `#S00048`, record 6, has one exact customer-name candidate.
- Unlinked quotations `#S00061`, record 19, and `#S00063`, record 22, have no exact customer-name candidate.
- Call records 1, 3 and 20 are linked to neither a customer nor a vendor.
- Quotation `#S00057`, record 17, links to customer 44 but its stored customer snapshot name differs.
- Quotation `#S00062`, record 20, links to customer 56 but its stored customer snapshot name differs.

These are not automatically corrected. A business owner must decide whether each difference is a valid historical snapshot, a renamed organisation or an incorrect relationship.

## Remaining risks

1. The production database password exposed in the original repository must be rotated before deployment; local remediation cannot rotate Hostinger credentials.
2. The legacy `owner` and `staff` columns remain for authentication compatibility and should be retired only after all accounts are reviewed and recovery is tested.
3. Assignments exist on current customers, activities and customer quotations; future opportunities, jobs and tickets must adopt the same policy before their routes are introduced.
4. Accepted commercial documents remain editable; immutability and amendments require a later controlled migration.
5. Monetary calculations currently use PHP floating-point arithmetic. Exact decimal services are required before finance modules.
6. Quotation JSON remains the authoritative immutable revision snapshot. Catalogue identity is now captured per selected line, but relational quotation lines and finance recognition are intentionally deferred.
7. The activity log is application-level history, not a tamper-evident ledger.
8. Private attachments, scheduled encrypted backups and monitoring are not yet implemented. Administrator MFA is implemented locally but must be enrolled and recovery-tested in staging before production.
9. Hostinger PHP, database, cron, filesystem, HTTPS forwarding and CLI capabilities still require production verification.
10. The current flat entry-point structure still mixes controller, business and presentation logic. Phase 1 only introduced Core primitives.

## Backup baseline

Before the migration, a local backup was written outside the web root and restored into a temporary database. The verified file is `C:\Projects\dt-workspace-private\backups\phase1-before-20261216-210705.sql`, size 532,360 bytes, SHA-256 `6070132B5924FFF2B9BCDF6766F538628ACB710442296438BAC89676ED8E438B`.

The backup and relocated source dump contain private business data and must not be committed, uploaded with public assets or shared through normal document channels.
