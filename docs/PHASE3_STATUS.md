# Phase 3 Status

> Status authority: `IMPLEMENTATION_ROADMAP.md` is the single source of truth for current completion, pending work and the project pause. This document retains detailed Phase 3 evidence.

## Increment 1: CRM and sales foundation

Status: implemented and verified locally on 17 December 2026.

Delivered:

- A reversible `20261217_004_phase3_crm_sales_foundation` migration.
- One normalized organisation per legacy customer, preserving exact source values and a unique legacy mapping.
- Separate contacts and locations populated only where source values exist.
- Ongoing compatibility synchronization when a legacy customer is created or edited.
- Native Phase 3 organisations for new records that do not need a legacy customer row.
- Account-manager and team ownership with existing RBAC visibility scopes.
- Configurable opportunity stages that remain separate from customer lifecycle.
- Opportunities with nullable estimates, expected close dates, assignment and immutable stage-history events.
- Assigned CRM tasks linked to organisations and opportunities.
- Permission-filtered lists, detail pages, edit workflows, global search, navigation and quick create.
- Admin pipeline configuration without deletion of referenced stages.
- Phase 3 reconciliation output and automated migration, RBAC and HTTP workflow checks.

Safety properties:

- No customer records were merged or deduplicated.
- No opportunity values, tasks or commercial facts were inferred during migration.
- Existing customer, quotation and revision records remain authoritative compatibility data.
- The migration rollback was executed and the migration was reapplied successfully on an isolated restored database.
- Admin, Sales and Engineer scoped direct-request checks passed.

## Increment 2: relationships, timeline and reconciliation

Status: implemented and verified locally on 17 December 2026.

Delivered:

- Multiple active/inactive contacts per organisation with job title, channels and optimistic concurrency.
- Multiple typed locations for registered, billing, delivery and service-site use.
- Protected compatibility contacts and locations that dual-write legacy customer fields.
- Normalized notes, calls, emails, meetings and site-visit interactions.
- A permission-filtered organisation timeline combining interactions, legacy calls, opportunity stage changes and tasks.
- An administrator-only reconciliation queue with durable, audited owner decisions.
- Detection of the current three unlinked quotations, three unlinked calls and two historical quotation-name mismatches.
- No automatic relinking or rewriting of historical quotation snapshots.

Validation:

- Migration `20261217_005_phase3_relationships_timeline` rolled back and reapplied on an isolated restored database.
- Admin contact/location and reconciliation workflows passed.
- Sales interaction/timeline workflow passed and reconciliation administration returned 403.
- All prior Phase 1–3 suites continue to pass.
- Live reconciliation remains 57/57 mapped organisations, zero unmapped customers and zero source-projection mismatches.

## Increment 3: catalogue, pricing and document numbering

Status: implemented and verified locally on 17 December 2026.

Delivered:

- Controlled product/service records, hierarchical categories and non-destructive activation.
- Currency-specific, dated sales price lists with one default list per currency.
- Sensitive default-cost projection guarded by the existing cost permission.
- Catalogue selection in the quotation editor while retaining manual lines.
- Immutable line snapshots containing catalogue identity, code, description, unit, price and authorized cost.
- Concurrency-safe automatic customer-quotation numbering with configurable prefix, suffix, padding and reset policy.
- Existing/manual quotation numbers preserved; the first available automatic number is `#S00064`.
- Admin management and Sales read-only RBAC, navigation and audit events.

Validation:

- Migration `20261217_006_catalogue_pricing_numbering` rolled back and reapplied on an isolated restored database.
- Migration created no sample categories, items or prices.
- Transaction rollback does not consume a number and occupied historical numbers are skipped.
- Admin catalogue/pricing/quotation workflows passed; Sales management routes returned 403.
- All Phase 1–3 automated suites continue to pass.

## Increment 4: approvals, immutable accepted state and retained PDFs

Status: implemented and verified locally on 17 December 2026.

Delivered:

- Mandatory approval before governed quotations can be Sent or Accepted.
- Admin-only approval with enforced creator/approver separation.
- Draft, Submitted, Approved, Sent, Accepted, Declined, Expired and Superseded workflow history.
- Locked editing after submission and controlled amendments from terminal revisions.
- Server-generated A4 PDFs retained against the approved revision with SHA-256 and verification reference.
- Grandfathering of all existing quotations until they are edited or submitted.

Validation:

- Migration `20261217_007_quotation_approvals_pdfs` rolled back and reapplied on an isolated restore.
- Full Draft-to-Accepted workflow and revision-2 amendment passed through HTTP.
- Direct locked saves and creator self-approval returned 422 and generated no PDF.
- All Phase 1–3 regression suites pass.

## Increment 5: sales orders

Status: implemented and verified locally on 17 December 2026.

Delivered:

- Sales orders generated only from the current Accepted, approved quotation revision.
- One active order per source revision, with Admin-cancelled replacements explicitly linked.
- Permanent snapshots of customer, items, prices, VAT, currency, terms and approved-PDF identity.
- Automatic `SO-00001` numbering using the existing locked sequence ledger.
- Draft, Confirmed, In Progress, Completed and Cancelled lifecycle with immutable events.
- Sales Draft metadata updates and Admin-only lifecycle/cancellation controls.
- No inventory, delivery, invoice or accounting side effects.

Validation:

- Migration `20261217_008_sales_orders` rolled back and reapplied on an isolated restore.
- Duplicate active-order creation returned 422.
- Cancellation preserved the snapshot and enabled linked replacement `SO-00002`.
- Confirmed orders rejected editing and the replacement completed successfully.
- All Phase 1–3 regression suites pass.

All planned Phase 3 implementation increments are complete locally. The owner must still decide the eight legacy reconciliation cases and approve final PDF legal/commercial wording before the Phase 3 exit gate is fully closed.

Production remains blocked by the production prerequisites in `IMPLEMENTATION_ROADMAP.md`. This increment has not been deployed to production.
