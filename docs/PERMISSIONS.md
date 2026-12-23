# DubaiTech Workspace Permissions

> Permission-delivery status is tracked in `IMPLEMENTATION_ROADMAP.md`. This document defines the authorization model and supporting detail.

## Phase 4 finance foundation

- `finance.settings.view`: view currencies, VAT codes and exchange rates.
- `finance.settings.manage`: maintain policy master data and Draft exchange rates.
- `finance.rates.approve`: approve and lock exchange rates.
- `finance.audit.view`: view immutable finance-policy events.

Admin and Accountant receive all four permissions with `all` scope. Sales, Engineer and Legacy Staff receive none by default.

## Phase 4 procurement commitments

The Procurement role receives vendor and supplier-quotation preparation, PO view/create/update/submit, and goods-receipt permissions. Admin and Accountant additionally receive supplier-quotation approval and PO approval, issue, cancellation, closure and amendment controls. Sales, Engineer and Legacy Staff receive no PO permissions by default.

## Phase 4 customer invoicing

Sales receives team-scoped invoice view/create/update/submit access. Admin and Accountant receive all invoice permissions, including issue and credit-note control. Engineer, Procurement and Legacy Staff receive no invoice permissions by default.

## Phase 4 customer receipts

- `finance.receipts.view`: view permitted receipts, allocations and retained PDFs.
- `finance.receipts.create`: create Draft receipts from open customer invoices.
- `finance.receipts.post`: confirm cleared funds and post a receipt.
- `finance.receipts.allocate`: allocate posted unapplied credit to open invoices.
- `finance.receipts.reverse`: fully reverse a Posted receipt with a reason.

Admin and Accountant receive all five permissions with `all` scope. Sales receives `finance.receipts.view` with `team` scope inherited from the source sales order. Engineer, Procurement and Legacy Staff receive none by default.

## Phase 4 vendor bills and supplier payments

- `finance.vendor_bills.view/create/submit`: view, prepare and submit governed PO-derived vendor bills.
- `finance.vendor_bills.post`: perform four-eyes posting and input-VAT review.
- `finance.vendor_bills.credit`: record and post supplier-issued credit notes.
- `finance.vendor_payments.view/create/post/allocate/reverse`: control supplier payment details, posting, allocation and reversal.

Admin and Accountant receive all permissions with `all` scope. Procurement receives bill view/create/submit only and can see non-sensitive payment-status summaries on bills. Procurement cannot retrieve supplier payment references or payment pages. Sales, Engineer and Legacy Staff receive none by default.

## Current state

Phase 2 replaces route decisions with database-driven RBAC. The legacy `owner`/`staff` column remains temporarily for authentication compatibility, but effective application access comes from `user_roles`, `role_permissions` and the permission service.

Phase 3 increment 1 extends the same scopes to `crm.organizations.*`, `crm.contacts.*`, `crm.locations.*`, `crm.tasks.*` and `sales.opportunities.*`. Admin can configure the opportunity pipeline through `admin.pipeline.manage`. Sales visibility is team scoped; Engineer organisation and task visibility is assignment scoped; Engineers have no opportunity permission.

Phase 3 increment 2 reuses scoped `crm.activities.*` permissions for normalized interactions. Only Admin receives `admin.crm_reconciliation.manage`; Sales and Engineer roles cannot access reconciliation cases or decisions.

Phase 3 increment 3 adds `catalog.items.view/create/update`, `catalog.categories.manage`, `catalog.prices.view/manage` and `admin.number_sequences.manage`. Admin receives all of them. Sales and Legacy Staff receive read-only item and price access. Default cost remains separately protected by `sales.costs.view`.

Phase 3 increment 4 adds `sales.quotations.submit`, `sales.quotations.approve`, `sales.quotations.transition` and `sales.quotations.amend`. Only Admin receives approval; the controller additionally rejects self-approval. Sales receives team-scoped submit/transition/amend rights, while Legacy Staff retains own-record compatibility scope. Approved PDFs reuse quotation view scope.

Phase 3 increment 5 adds `sales.orders.view/create/update/control/cancel`. Sales receives team-scoped view, create and Draft-update rights. Legacy Staff receives own-record compatibility scope. Only Admin receives order control and cancellation rights.

Existing owners are mapped to Admin. Existing staff are mapped to Legacy Staff until an administrator reviews them; the migration intentionally does not infer whether a staff account belongs to Sales or Engineering.

## Target model

Permissions use an action key plus an independently evaluated record visibility scope.

Example action keys:

- `crm.customers.view`, `crm.customers.create`, `crm.customers.update`.
- `sales.quotations.view`, `sales.quotations.approve`, `sales.costs.view`, `sales.profit.view`.
- `procurement.supplier_quotes.view`, `procurement.vendor_payments.record`.
- `operations.tickets.assign`, `operations.site_visits.complete`.
- `finance.invoices.post`, `finance.receipts.allocate`.
- `reports.sales.export`, `admin.users.manage`, `admin.audit.view`.

Supported scopes:

- `none`: no records.
- `own`: records created by the user.
- `assigned`: records explicitly assigned to the user.
- `team`: records owned or assigned within the user's teams.
- `all`: every authorised business record.

The effective scope is the most permissive grant from the user's active roles, constrained by module-specific rules and sensitive-field permissions.

## Initial role intent

| Capability | Admin | Sales | Engineer/Technician |
| --- | --- | --- | --- |
| User, role and company administration | All | None | None |
| Customers and contacts | All | Assigned/Team | Assigned job contacts only |
| Opportunities and activities | All | Assigned/Team | None unless job-related |
| Customer quotations | All | Assigned/Team | None by default |
| Internal costs and profit | Configurable, initially All | Separately configurable | None |
| Vendors and supplier pricing | All | Separately configurable | None |
| Tickets, site visits and projects | All | Read applicable customer work | Assigned/Team |
| Timesheets | All | Own if enabled | Own/Assigned |
| Finance and tax | Separately configurable | None by default | None |
| Reports and exports | Per-report permission | Per-report permission | Operational only |
| Audit logs | All | None | None |

Admin means full authorised business access, not unrestricted infrastructure or database access.

## Sensitive information controls

The following require distinct permissions and query projections:

- Item costs and protected labour rates.
- Supplier identity and pricing.
- Estimated and actual profit/margin.
- Customer and vendor financial records.
- Bulk exports and PDFs.
- Attachments and personal contact details outside an assignment.

Engineers must never receive internal costs, supplier pricing, profit, finance or protected labour-rate data. Removing a field from HTML is insufficient; repositories and serializers must not select or return it.

## Enforcement architecture

1. Authentication resolves the active user.
2. A permission service resolves action grants and maximum scopes.
3. A policy evaluates the target record and assignment/team relationships.
4. Repositories add scope predicates before data is fetched.
5. Controllers check create/approve/export actions.
6. Templates render only already-authorised data and actions.
7. Audit records capture sensitive actions and permission changes.

The same process applies to list counts, search suggestions, exports, PDFs, attachments, scheduled jobs and APIs.

## Implemented RBAC tables

- `roles(id,role_key,name,active,system_role,created_at,updated_at)`.
- `permissions(id,permission_key,module_key,action_key,description,is_sensitive,created_at)`.
- `role_permissions(role_id,permission_id,visibility_scope)`.
- `user_roles(user_id,role_id,assigned_by,assigned_at)`.
- `teams` and `team_members`.

Current customers, activities and customer quotations have explicit person/team assignments. Future module records must add the same relationship before assigned/team scopes are enabled. Role, grant, membership and assignment changes write to the existing application activity log; role, grant and membership changes revoke affected sessions.

## Migration from owner/staff

1. Seed Admin, Sales and Engineer/Technician definitions through a migration.
2. Map the existing owner to Admin.
3. Keep existing staff in Legacy Staff until owner review; do not infer engineer roles.
4. Assign reviewed users to Sales or Engineer/Technician in the role administration page.
5. Assign current records through Administration → Teams & assignments before moving users to restrictive assigned/team roles.
6. Retain an emergency Admin recovery procedure and test it before production.

## Required permission tests

- Deny-by-default for an unknown permission.
- Each scope filters list, detail, count, search and export identically.
- Direct URL and forged POST requests are denied.
- Engineers cannot retrieve sensitive fields through HTML, JSON, CSV, PDF, print or attachments.
- Permission changes revoke active sessions or refresh effective grants safely.
- Disabled users and expired role assignments are denied.
- Admin recovery does not bypass audit logging.
