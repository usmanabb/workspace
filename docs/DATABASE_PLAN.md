# DubaiTech Workspace Database Plan

> Migration delivery status is tracked in `IMPLEMENTATION_ROADMAP.md`. This document defines database strategy and supporting migration evidence.

## Phase 4 finance foundation

Migration `20261218_009_finance_foundation` adds `finance_currencies`, `finance_exchange_rates`, `finance_tax_codes` and `finance_policy_events`. It creates no transactional finance documents or balances. Exchange rates progress from Draft to Approved; Approved records are treated as locked application records and corrections use a new dated record.

## Phase 4 procurement commitments

Migrations `20261218_010_procurement_commitments` through `20261218_013_accountant_workspace_access` add supplier-quotation revisions/workflows, purchase orders/revisions/events, immutable goods receipts and complete role entry permissions. Existing supplier quotations are preserved as Draft revision 1. No PO, GRN, bill, payment, inventory value or accounting posting is fabricated.

## Phase 4 customer invoicing

Migrations `20261218_014_customer_invoices` and `20261218_015_sales_order_invoice_revision` add customer invoices, normalized lines, immutable events, retained PDFs, full tax credit notes and document sequences. Drafts do not consume legal numbers. The migration fabricates no invoices or credit notes.

## Phase 4 customer receipts

Migration `20261218_016_customer_receipts` adds Draft/Posted/Reversed customer receipts, append-only invoice allocations, explicit allocation releases, immutable events and retained receipt PDFs. A customer identity key supports same-customer allocation without rewriting invoice snapshots. Posted allocations drive Issued, Part-paid and Paid invoice status; full credit notes release allocations as unapplied customer credit. The migration fabricates no receipts, allocations or balances.

## Phase 4 vendor bills and supplier payments

Migration `20261218_017_vendor_bills_payments` adds PO/GRN-matched vendor bills, normalized tax lines, retained supplier PDFs, supplier-issued credit notes, credit allocations, supplier payments, payment allocations and immutable events. It uses separate governed tables and leaves the legacy quotation-stage `vendor_payments` history unchanged and read-only. Migration `20261218_018_vendor_einvoice_readiness` adds optional eInvoice UUID, supplier endpoint and structured-document reference fields without transmission. Neither migration fabricates bills, credits, payments or balances.

## Database strategy

Preserve the current database and normalise it incrementally. Existing JSON documents remain authoritative historical snapshots until relational replacements have been populated, reconciled and explicitly approved. No migration may infer unknown financial facts or merge ambiguous customer records.

## Migration rules

1. Take and restore-verify a backup before applying schema changes.
2. Run reconciliation before and after every migration batch.
3. Apply versioned migrations in filename order.
4. Record the SHA-256 checksum and reject changes to an applied migration.
5. Make each migration safe to rerun after partial MySQL DDL execution.
6. Supply a tested down action or a documented restore procedure.
7. Add nullable structures first, backfill separately, validate, then add stricter constraints.
8. Never drop original columns or JSON snapshots in the same release that introduces replacements.
9. Deploy schema changes before code that requires them; keep the previous application version compatible during rollback windows.

For isolated restore tests, use a database-neutral dump or explicitly rewrite the dump's `CREATE DATABASE`/`USE` directives. A dump created with `mysqldump --databases` intentionally restores to its recorded database name even when a different positional database name is supplied.

## Phase 1 migration

`20261216_001_foundation_indexes` creates `schema_migrations` and adds non-destructive indexes for current ownership, relationships, dates, statuses and audit queries. It changes no business row values. It was applied, rerun, rolled back and reapplied successfully on the local database.

## Phase 3 foundation migration

`20261217_004_phase3_crm_sales_foundation` adds normalized organisations, contacts, locations, opportunity stages, opportunities, stage history and CRM tasks. It creates a unique one-to-one mapping for every legacy customer and copies only exact source values. It does not infer opportunities, tasks, values or deduplication decisions. Legacy customer edits synchronize the mapped projection during the compatibility period. The migration was applied, rolled back and reapplied successfully on an isolated restored database before local application.

`20261217_005_phase3_relationships_timeline` adds optimistic concurrency for contacts and locations, normalized CRM interactions, and durable reconciliation cases with audited decisions. The detector currently represents eight historical review items without changing their source records. The migration was rolled back and reapplied successfully on an isolated restored database.

`20261217_006_catalogue_pricing_numbering` adds catalogue categories/items, dated sales price lists, a locked document-number sequence and a reservation ledger. It seeds no catalogue business data. The customer-quotation sequence is derived from existing `#S` numbers and begins at `#S00064`; manual and historical numbers are not rewritten. The migration was rolled back and reapplied successfully on an isolated restored database.

`20261217_007_quotation_approvals_pdfs` adds current quotation workflow state, immutable workflow events and retained approved-revision PDFs. Existing quotations are not backfilled and remain grandfathered. PDF bytes are stored with revision identity, SHA-256 and verification reference so hosting filesystem paths cannot break retention.

`20261217_008_sales_orders` adds immutable quotation-derived sales-order snapshots and lifecycle events. A nullable unique source key enforces one active order per accepted revision; cancellation clears only that key, preserving the cancelled record while allowing an explicitly linked replacement. The generic document-number ledger supplies `SO-` numbers transactionally.

## Current data model risks

- `customers` combines organisation and one contact.
- Addresses and contact channels are single-value fields.
- Quotation items, costs, currency, terms and customer snapshots live in JSON.
- Vendor commercial terms live in JSON.
- Customer and call links are nullable and do not all have foreign keys.
- Creator relationships generally lack foreign keys because historical users may need preservation.
- Monetary services use floating-point arithmetic despite DECIMAL storage for header totals.
- Business settings, stages, outcomes, currencies and company identity are hard-coded.
- Accepted-document immutability is not represented in the schema.

## Planned relational model

### Administration and permissions

- `roles`, `permissions`, `role_permissions`, `user_roles` and optional scoped grants.
- `teams`, `team_members` and user assignment relationships.
- `company_settings`, `document_number_sequences`, `tax_codes`, `currencies` and `exchange_rates`.
- `schema_migrations` remains the technical migration ledger.

### CRM

- `organisations` for legal/customer entities.
- `contacts` with multiple organisation contacts and a primary flag.
- `organisation_addresses` with billing, service, delivery and registered types.
- `customer_accounts` for lifecycle status, classification and account manager.
- `activities`, `tasks`, `task_assignments` and `documents`.
- Opportunity stages remain in `opportunities`; they do not overwrite customer lifecycle status.

### Catalogue and sales

- `products`, `services`, `categories`, `price_lists` and dated `price_list_items`.
- `opportunities` and `opportunity_stage_history`.
- `sales_quotes`, `sales_quote_versions` and `sales_quote_lines`.
- Immutable document snapshots retained per issued revision.
- `proposals`, `sales_orders`, amendments and approval records.

### Procurement

- `supplier_quotes`, versions and line items.
- `purchase_orders`, line items, approvals and delivery records.
- Vendor terms remain versioned on committed documents.

### Operations and contracts

- `tickets`, assignments, SLA events, site visits, site visit media, acknowledgements and timesheets.
- `projects`, project tasks, materials and protected labour costing.
- `customer_assets`, `contracts`, entitlements, subscriptions and renewals.

### Finance

- Customer invoices and invoice lines.
- Customer receipts and receipt allocations.
- Vendor bills and bill lines.
- Vendor payments and payment allocations.
- Expenses, credit notes, advances, tax lines and recognition events.
- Estimated and actual direct costs remain distinct.

## Monetary representation

- Store transaction amounts as `DECIMAL`, with currency code on every monetary document.
- Use an application decimal value object; do not use binary floats for accounting decisions.
- Store tax, discounts, net amounts and gross amounts separately.
- Store exchange rates with effective date, source, approval state and sufficient precision.
- Convert only for reporting; preserve original document currency values.
- Treat null cost as unknown. Do not coerce it to zero.
- Protect division by zero when calculating margin.

## Normalisation sequence

1. Add new relational tables and mapping columns without changing legacy reads.
2. Produce candidate mappings for customers, contacts and documents.
3. Report duplicates and ambiguous mappings for human resolution.
4. Backfill only approved mappings and retain provenance.
5. Dual-read and compare old JSON with relational projections.
6. Switch one workflow to relational writes plus immutable JSON snapshots.
7. Monitor and reconcile before migrating the next workflow.
8. Retire legacy current-state fields only after a separately approved retention period.

## Existing reconciliation queue

- Review quotation records 6, 19 and 22 because they have no `customer_id`.
- Review calls 1, 3 and 20 because they have no customer or vendor link.
- Review quotations 17 and 20 because stored customer snapshot names differ from their linked customer records.
- Do not modify these records automatically. The snapshot difference may be historically correct.

## Index and constraint plan

Phase 1 added indexes only. Later migrations may add foreign keys after orphan checks, with explicit delete behaviour. Unique constraints will protect document sequence numbers, version numbers, role/permission keys and payment allocations. Search requirements should be measured before adding full-text or specialised indexes.

## Rollback

Run `php bin/migrate.php --rollback` with the correct external configuration to remove the last migration batch. This drops only Phase 1 indexes and its migration record. If validation fails or any business data changes unexpectedly, stop the application and restore the verified pre-change backup rather than attempting ad-hoc corrections.
