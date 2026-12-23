# DubaiTech Workspace Implementation Roadmap

This file is the single source of truth for delivery scope and status. Detailed documents such as `CURRENT_STATE.md`, `DATABASE_PLAN.md`, `PERMISSIONS.md`, `PHASE2_STATUS.md`, `PHASE3_STATUS.md` and `TEST_PLAN.md` provide supporting design and test evidence. If their status wording conflicts with this roadmap, this roadmap takes precedence.

Last updated: 23 December 2026  
Current decision: Move to UI/UX and owner-led structural review before formal feature and flow testing. Pause feature increments that depend on owner decisions, Finance reconciliation, provider choices or staging.  
Production status: not deployed; production has not been changed.

## Status legend

- `[x]` Completed and verified locally.
- `[ ]` Pending.
- `[!]` Blocked by an external prerequisite or owner decision.
- `[~]` Partially complete or intentionally retained as a compatibility layer.

## Portfolio status

| Phase | Scope | Status | Completion basis | Next decision |
| --- | --- | --- | --- | --- |
| 1 | Security and technical foundation | Local complete; production gates pending | Implementation and isolated rollback/recovery tests passed | Complete production-readiness checklist |
| 2 | Interface, authentication and RBAC | Local complete; production gates pending | Admin, Sales and Engineer permission matrices passed | Human release-package visual check |
| 3 | CRM, sales and catalogue | Local implementation complete; owner exit items pending | Increments 1–5 implemented and verified | Decide eight reconciliation cases and approve PDF wording |
| 4 | Procurement, finance and profitability | Increments 1–7 available locally | Finance workflows and point-in-time recognition verified locally | Assign finance roles and review remaining reconciliation and refund cases |
| 5 | Engineering, projects and AMC | Increments 1–10 available locally; Increment 12 technical checks passed | Isolated Engineer acceptance matrix passed; optional Increment 11 deferred | Assign intended Engineer and Finance accounts and record owner acceptance |
| 6 | Reports, commissions and integrations | Increment 2 operational reports, Increment 8 SLA runner and Increment 9 SLA health check available locally; Increment 3 policy drafted | Reports, SLA runner and health transitions verified with isolated records | Approve the commission policy. Agree staging scheduler and alert settings. Reconcile Finance source workflows |
| UI/UX | Design and structural review | Current stage | Agree the revised layouts, navigation and workflow structure with the owner | Capture owner changes and select the first workflow to review |
| Acceptance | Feature and workflow testing | Planned after UI/UX and structural review | Rehearse the approved day-to-day flows with the intended roles and record results | Confirm the final test scope after the review |
| Release | Staging and production | Release increments R1–R5 planned | The production-readiness checklist defines the exit criteria | Confirm release scope, owners and access |

## Delivery sequence

1. **Review UI/UX and structure.** Record the owner's proposed changes and confirm which screens, roles and workflow handoffs they affect.
2. **Implement the agreed changes.** Review the revised flows locally on desktop and mobile and agree what belongs in the acceptance build.
3. **Plan and run feature and workflow testing.** Assign the intended users, rehearse the included workflows and record Phase 5 access and owner acceptance where applicable.
4. **Resume dependent increments when ready.** Keep open Phase 3 decisions, Phase 4 finance reconciliation, Phase 6 commissions and provider selections visible. Configure the SLA job and monitoring during staging if included in the release.
5. **Release the agreed scope.** Staging, restore rehearsal and owner approval are required before cutover. Future reports and integrations can ship separately.

## Verified local baseline

- [x] Local application runs at `http://127.0.0.1:8096/`.
- [x] Thirty checksummed migrations are applied.
- [x] Phase 1, Phase 2, MFA, Phase 3 foundation, and Increment 2–5 suites pass.
- [x] Phase 3 Increment 3 migration was applied, rolled back and reapplied on an isolated restored database.
- [x] Admin and Sales Increment 3 HTTP workflows pass.
- [x] Increment 4 migration was rolled back and reapplied on an isolated restored database.
- [x] Increment 4 Draft, submission, four-eyes approval, PDF, acceptance and amendment HTTP workflows pass.
- [x] Creator self-approval and direct locked-save bypass attempts are denied.
- [x] Increment 5 migration was rolled back and reapplied on an isolated restored database.
- [x] Sales-order creation, duplicate prevention, cancellation, replacement and completion HTTP workflows pass.
- [x] Receipt migration apply/rollback/reapply, domain checks and authenticated create/post/allocate/reverse HTTP workflows pass.
- [x] Customer receipts and allocations remain empty locally; the next receipt number is `RCT-00001`.
- [x] Vendor-bill/payment migrations, domain checks and authenticated Procurement/Accountant workflows pass.
- [x] Vendor bills, supplier credits and governed supplier payments remain empty locally; next numbers are `BILL-00001`, `VCN-00001` and `VPM-00001`.
- [x] Reconciliation passes for quotation JSON, totals, revisions and relationships.
- [x] All 57 legacy customers map to 57 organisations with zero source-projection mismatches.
- [x] Historical baseline remains 21 quotations, 64 revisions, 57 customers, 6 vendors, 5 supplier quotations, 0 vendor payments and 30 call reports.
- [x] Eight legacy relationship cases remain deliberately queued for owner review: three unlinked quotations, three unlinked calls and two quotation/customer name differences.
- [x] Catalogue, categories and price lists contain no fabricated business records.
- [x] The next automatic customer-quotation number is `#S00064`.
- [x] The next automatic sales-order number is `SO-00001` and no sales orders were fabricated.
- [x] Verified Phase 3 Increment 3–5 and Phase 4 Increment 1–7 code/database restore points are stored outside the web root.

## Production-readiness checklist

These items block every production deployment, regardless of phase completion.

### Credentials and hosting

- [!] Rotate the production database password exposed in the original project material.
- [ ] Create least-privilege production and staging database users.
- [ ] Verify Hostinger PHP version and required extensions.
- [ ] Verify Hostinger MariaDB/MySQL version and SQL-mode compatibility.
- [ ] Verify HTTPS forwarding variables, HSTS behaviour and secure session cookies.
- [ ] Verify CLI, cron, private filesystem paths and writable log/temporary directories.

### Source and release control

- [ ] Establish a private Git remote.
- [ ] Review and create the approved initial commit.
- [ ] Protect the main branch and define review/release rules.
- [ ] Build a production release package that excludes private configuration, backups, tests, logs and internal documentation where appropriate.
- [ ] Confirm protected paths return 403/404 under the production Apache configuration.

### Backup, staging and operations

- [ ] Create staging from a current owner-approved production backup.
- [ ] Run every migration, rollback and automated suite in staging.
- [ ] Complete an authenticated human visual check on desktop and mobile widths.
- [ ] Configure private production logs and retention.
- [ ] Configure encrypted off-site database and attachment backups.
- [ ] Perform and document a production-style restore drill.
- [ ] Assign incident, backup, restore, database and release owners.
- [ ] Define maintenance-window, rollback and user-notification procedures.
- [!] Obtain explicit owner deployment approval and a maintenance window.

### Planned release increments

Each increment below sequences the production-readiness checklist above, which remains the completion record for its individual checks.

- [ ] **R1 — Hosting, credentials and release control.** Confirm hosting capabilities, rotate the exposed production database password, create scoped database accounts and establish the approved private source and release process. Verify the package contents, HTTPS, and protected paths. Requires hosting and repository access.
- [ ] **R2 — Staging and owner acceptance.** Restore an approved copy, apply the intended release migrations, run the automated suites, and complete the role matrix and desktop/mobile visual pass. Record which Phase 2–5 owner checks apply to this release and complete them.
- [ ] **R3 — Backup, restore and operational handoff.** Assign the operational owners, configure private logs and backups, and demonstrate a restore and rollback on staging. Record the recovery procedure and maintenance-window checklist.
- [ ] **R4 — UAE eInvoicing readiness.** Reconfirm the applicable obligations and timing with Finance, select and onboard an Accredited Service Provider, and verify the structured document exchange and reconciliation in a test environment. Requires Finance and provider decisions. The release scope must account for any obligations that apply to it.
- [!] **R5 — Production cutover and verification.** Requires the applicable release checks, explicit owner approval, and a maintenance window. Take and verify a pre-release backup, apply the approved package, verify login, permissions and critical records, and hand over post-release monitoring.

## Phase 1 — Security and technical foundation

Status: local implementation complete; production-readiness checklist remains open.

### Completed

- [x] Verified pre-change database backup and restore.
- [x] Removed repository-held database credentials.
- [x] Moved the supplied business dump outside the web root and verified its checksum.
- [x] Added external/environment configuration and safe local credentials.
- [x] Hardened Apache rules, the PHP development router and HTTP security headers.
- [x] Disabled web installation by default.
- [x] Added private error logging with display errors disabled.
- [x] Added database, migration, notification and reconciliation services.
- [x] Added versioned, checksummed and reversible migrations.
- [x] Added non-destructive operational indexes.
- [x] Added isolated database and authenticated HTTP workflow tests.
- [x] Added local startup tooling and ignore rules for secrets and generated files.
- [x] Documented architecture, database, UI, permissions and tests.

### Exit gate

- [x] Local exit gate passed.
- [ ] Production exit gate: complete every item in the production-readiness checklist and confirm no unresolved high-severity issue.

## Phase 2 — Tabler interface, authentication and RBAC

Status: local implementation complete; human production-package visual check pending.

### Completed

- [x] Added pinned local Tabler 1.8.4 assets and shared responsive layout.
- [x] Added sidebar, top bar, breadcrumbs, global search and quick-create navigation.
- [x] Corrected local static-asset routing and verified private application/dependency paths remain denied.
- [x] Added database-driven roles, permissions, visibility scopes, teams and membership.
- [x] Seeded Admin, Sales, Engineer/Technician and transitional Legacy Staff roles.
- [x] Enforced permissions on routes, records, lists, counts, search, exports and sensitive fields.
- [x] Added user-role and permission-scope administration with session revocation.
- [x] Added person/team assignments for customers, calls and customer quotations.
- [x] Added assignment audit history and notifications.
- [x] Added mandatory Administrator TOTP MFA, encrypted secrets, replay prevention and recovery codes.
- [x] Added notification centre and pagination.
- [x] Added responsive, focus-visible, touch-target and reduced-motion styling.
- [x] Passed Admin, Sales and Engineer/Technician direct-request and sensitive-data matrices.
- [x] Passed forged-cost-input protection.

### Pending release checks

- [ ] Perform a human visual pass using the final production-style package on desktop and mobile widths.
- [ ] Review every Legacy Staff account and assign its intended long-term role before retiring compatibility access.

### Exit gate

- [x] Local exit gate passed.
- [ ] Production exit gate: visual pass complete, staging permission matrix green and production-readiness checklist complete.

## Phase 3 — CRM, sales and catalogue

Status: all five implementation increments are complete locally. Owner exit items remain below.

### Increment 1 — CRM and sales foundation

- [x] Add normalized organisations without merging or deduplicating legacy customers.
- [x] Add primary contacts and locations only where source values exist.
- [x] Add exact legacy mapping and compatibility synchronization.
- [x] Add account-manager and team ownership.
- [x] Add assigned CRM tasks.
- [x] Add configurable opportunity stages and immutable stage history.
- [x] Add permission-filtered lists, detail pages, search and dashboard integration.
- [x] Pass migration rollback/reapply, reconciliation and role-scope tests.

### Increment 2 — Relationships, timeline and reconciliation

- [x] Add multiple contacts with optimistic concurrency.
- [x] Add multiple registered, billing, delivery and service locations.
- [x] Preserve compatibility fields through protected dual writes.
- [x] Add normalized calls, notes, emails, meetings and site visits.
- [x] Add a combined organisation timeline.
- [x] Add an audited Admin-only reconciliation decision queue.
- [x] Preserve historical quotation snapshots without automatic relinking.
- [x] Pass Admin/Sales workflows and direct-request denial checks.

### Increment 3 — Catalogue, pricing and numbering

- [x] Add hierarchical catalogue categories with non-destructive activation.
- [x] Add controlled product and service records.
- [x] Protect default internal cost with `sales.costs.view`.
- [x] Add dated, currency-specific sales price lists.
- [x] Add quotation catalogue selection while retaining manual lines.
- [x] Store code, description, unit, price, catalogue identity and authorized cost as a quotation-revision snapshot.
- [x] Add concurrency-safe document-number sequences and reservation ledger.
- [x] Preserve every historical and manually entered quotation number.
- [x] Seed the sequence from historical data; next number is `#S00064`.
- [x] Add Admin management and Sales read-only RBAC.
- [x] Pass isolated rollback/reapply, transaction rollback, HTTP workflow and full regression tests.

### Increment 4 — Approvals, accepted-state control and PDFs

Status: complete and verified locally on 17 December 2026.

- [x] Require approval for every governed quotation before Sent or Accepted.
- [x] Restrict approval to Admin and prohibit creator self-approval.
- [x] Support return-for-changes and resubmission with an approval note.
- [x] Define Draft, Submitted, Approved, Sent, Accepted, Declined, Expired and Superseded transitions.
- [x] Prevent ordinary edits after submission and to accepted quotations.
- [x] Open accepted changes only through an audited amendment and new Draft revision.
- [x] Add proposal workflow and immutable approval events.
- [x] Lock Dompdf 3.1.6 and validate it against PHP 8.2 and installed extensions.
- [x] Generate and retain an A4 PDF for the specific approved revision.
- [x] Store PDF SHA-256, byte size and verification reference.
- [x] Protect PDF access with quotation visibility scope.
- [x] Grandfather existing quotations until their next edit or submission.
- [x] Pass migration rollback, authorization, self-approval denial, immutability, amendment and PDF tests.

### Increment 5 — Sales orders

Status: complete and verified locally on 17 December 2026.

- [x] Create orders only from the current Accepted, approved quotation revision.
- [x] Enforce at most one active order per accepted revision.
- [x] Allow replacement only after Admin cancellation and link it to the cancelled order.
- [x] Permanently snapshot customer, items, prices, VAT, currency and terms.
- [x] Add automatic numbering beginning at `SO-00001`.
- [x] Add Draft, Confirmed, In Progress, Completed and Cancelled lifecycle states.
- [x] Allow Sales to create and update Draft operational details.
- [x] Restrict confirmation, progress, completion and cancellation controls to Admin.
- [x] Lock editing after confirmation.
- [x] Preserve source quotation revision and approved-PDF verification references.
- [x] Add immutable lifecycle events and replacement history.
- [x] Keep inventory, delivery, invoicing and accounting side effects out of this increment.
- [x] Pass migration rollback, authorization, duplicate, cancellation, replacement, immutability and lifecycle tests.

### Phase 3 owner decisions still required

- [ ] Review and decide the eight legacy reconciliation cases.
- [x] Confirm approval policy and approver hierarchy.
- [x] Confirm accepted-quotation amendment policy.
- [ ] Approve the server-generated PDF layout and legal/commercial wording.
- [x] Confirm sales-order lifecycle and cancellation/replacement rules.
- [x] Approve and complete Phase 3 Increment 4.

### Exit gate

- [x] Increments 1–5 complete.
- [ ] All legacy reconciliation cases have recorded owner decisions.
- [x] Accepted documents are immutable except through an audited amendment.
- [x] PDFs reproduce an immutable approved revision.
- [x] Sales orders originate only from an accepted, approved revision.
- [x] Dual-read reconciliation passes and historical snapshots remain unchanged.

## Phase 4 — Procurement, finance and profitability

Status: Increments 1–7 are available locally. Finance owner acceptance is pending.

### Approved finance policies

- [x] Treat this workspace as an operational finance subledger, not a statutory general ledger.
- [x] Use AED as base currency and retain each source document's immutable currency.
- [x] Use approved, effective-dated exchange rates; an Approved rate is locked and corrections use a new dated record.
- [x] Use exact base-10 arithmetic: money at two decimals and rates/prices at up to six decimals, with half-up rounding.
- [x] Support UAE VAT treatments: Standard 5%, Zero-rated, Exempt and Out of scope; calculate and round VAT per line.
- [x] Require explicit receipt/payment allocations; preserve overpayments as unapplied credit.
- [x] Restrict issue, approval, allocation, void, credit, exchange-rate and recognition controls to Admin/Accountant.
- [x] Keep estimated profit separate from recognized gross profit.
- [x] Correct issued financial records through immutable reversal/credit documents, not destructive edits.
- [x] Treat purchase orders and deliveries as commitments only, with no accounting posting.
- [x] Exclude general ledger, inventory valuation, bank reconciliation and statutory VAT-return filing.

### Increment 1 — Finance calculation and policy foundation

- [x] Add a floating-point-free exact decimal calculation service.
- [x] Add AED base currency plus controlled active currency records.
- [x] Add dated Draft/Approved exchange rates and Approved-only lookup.
- [x] Add UAE VAT codes and validity dates.
- [x] Add an Accountant role and sensitive finance settings/approval/audit permissions.
- [x] Add immutable finance-policy events.
- [x] Add an Admin/Accountant policy-settings interface.
- [x] Seed only approved policy master data; fabricate no exchange rates, transactions or balances.
- [x] Pass isolated migration apply/rollback/reapply, decimal, VAT, RBAC, approval and audit tests.

### Increment 2 — Purchase orders, deliveries and commitments

- [x] Approve purchase-order, four-eyes approval, delivery, cancellation and amendment policies.
- [x] Preserve every legacy supplier quotation as revision 1 without automatically approving it.
- [x] Add Draft, Submitted, Approved, Returned and amended supplier-quotation revision control.
- [x] Require an approved current supplier-quotation revision before PO generation.
- [x] Add automatic `PO-00001` and `GRN-00001` numbering.
- [x] Permanently snapshot supplier, items, quantities, prices, VAT, currency and terms.
- [x] Add Draft, Submitted, Returned, Approved, Issued, Partially Delivered, Fully Delivered, Closed and Cancelled PO states.
- [x] Prevent PO creators from approving their own orders.
- [x] Add immutable partial/full goods receipts and prevent over-receipt per line.
- [x] Add audited PO cancellation, replacement eligibility and issued-order amendment revisions.
- [x] Add usable Procurement and Accountant workspace access while reserving controls for Admin/Accountant.
- [x] Treat POs and deliveries as commitments only, with no automatic finance or inventory posting.
- [x] Pass isolated rollback/reapply, lifecycle, RBAC, snapshot, receipt and full regression tests.

### Increment 3 — Customer invoices and tax credit notes

- [x] Approve source-order, issue, tax-point, numbering, due-date, correction and currency policies.
- [x] Add Advance, Progress and Final invoices from eligible sales orders.
- [x] Prevent cumulative active invoice quantities from exceeding the sales order.
- [x] Assign `INV-00001` numbers only when a second authorized user issues an invoice.
- [x] Permanently snapshot customer, TRN, order lines, discounts, VAT, currency and AED conversion.
- [x] Require effective approved exchange rates for non-AED invoices.
- [x] Retain immutable issued A4 PDFs with SHA-256 verification.
- [x] Correct issued invoices through governed full tax credit notes beginning at `CN-00001`.
- [x] Apply team-scoped Sales preparation and Admin/Accountant issue controls.
- [x] Pass isolated rollback/reapply, exact calculation, scope, four-eyes, PDF and HTTP tests.

### Increment 4 — Customer receipts and allocations

Status: complete and verified locally on 18 December 2026.

- [x] Approve receipt methods, references, allocation, unapplied-credit, cheque-clearance and reversal policies.
- [x] Permit receipts only against Issued or Part-paid customer invoices.
- [x] Keep new receipts unnumbered in Draft and assign sequential `RCT-00001` numbers only at posting.
- [x] Support Bank Transfer, Cash, Card, Cheque, Online Gateway and Other methods with mandatory payment date and external reference.
- [x] Treat posting as confirmation that funds, including cheques, have cleared; reject future-dated receipt records.
- [x] Restrict create, post, allocate and reverse controls to Admin/Accountant while giving Sales team-scoped read-only access.
- [x] Support partial payments, one receipt across multiple invoices, multiple receipts against one invoice and same-currency allocation only.
- [x] Prevent allocations beyond the receipt amount or invoice outstanding balance.
- [x] Preserve unallocated amounts and allocations released by full credit notes as unapplied customer credit.
- [x] Recalculate invoice status automatically between Issued, Part-paid and Paid; preserve Credited after a full credit note.
- [x] Make Posted receipts immutable and require a reasoned full reversal for correction.
- [x] Retain an A4 receipt acknowledgment PDF with SHA-256 verification at posting.
- [x] Audit creation, posting, allocation, allocation release and reversal events.
- [x] Pass isolated apply/rollback/reapply, exact allocation, reversal, credit-release, PDF, RBAC and authenticated HTTP tests.

### Increment 5 — Vendor bills, supplier payments and allocations

Status: complete and verified locally on 18 December 2026. Production remains unchanged.

#### Approved vendor-bill policies

- [x] Approve the recommended vendor-bill, supplier-credit, supplier-payment and allocation policies.
- [x] Create bills only from Issued, Partially Delivered, Fully Delivered or Closed purchase orders; allow multiple bills per PO but only one PO and supplier per bill.
- [x] Require the supplier's invoice number, invoice date, supply date, due date, supplier identity, currency, line quantities/prices/VAT and an invoice copy; require a supplier TRN for positive-rate VAT while permitting legitimate non-VAT suppliers on non-VAT tax codes; reject duplicate supplier invoice numbers for the same supplier.
- [x] Use three-way matching for goods: billed quantity cannot exceed cumulative GRN quantity not already billed.
- [x] Permit service, advance and other non-GRN billing only within remaining PO quantity/value and with a mandatory documented match exception reviewed at posting.
- [x] Use Draft, Submitted, Returned, Posted, Part-paid, Paid and Credited states; assign internal `BILL-00001` numbering only when a second authorized user posts the bill.
- [x] Make Posted bills immutable; corrections require a separately governed supplier credit-note record rather than edits or deletion.
- [x] Record only supplier-issued partial or full credit notes against a Posted/Part-paid/Paid bill, retain the external credit-note number/copy and assign internal `VCN-00001` numbering through four-eyes posting.
- [x] Apply supplier credits before calculating bill outstanding; if an already-paid bill produces excess credit, preserve it as unapplied supplier credit and never infer a cash refund.
- [x] Require an approved effective-dated AED exchange rate on the supply date for non-AED bills and retain original currency plus AED values.
- [x] Validate received tax-invoice particulars and record input-VAT treatment as Pending review, Recoverable or Blocked without filing a VAT return or creating general-ledger entries.
- [x] Preserve the supplier invoice copy with MIME/size controls and SHA-256 verification; retained copies are evidence, not UAE structured eInvoices.

#### Approved supplier-payment policies

- [x] Use Draft, Posted and Reversed payment states; assign `VPM-00001` only when a second Admin/Accountant posts cleared funds.
- [x] Support Bank Transfer, Cash, Card, Cheque, Online Gateway and Other, with mandatory payment date, external reference, supplier and currency.
- [x] Keep future-dated or uncleared cheques in Draft and exclude them from bill balances.
- [x] Permit partial payments, one payment across multiple bills and multiple payments against one bill for the same supplier and currency only.
- [x] Prevent allocation beyond either unapplied payment value or bill outstanding value; retain any remainder as unapplied supplier advance.
- [x] Recalculate Posted bills automatically between Posted, Part-paid and Paid; full payment reversal restores the correct prior balance.
- [x] Make Posted payments immutable; corrections use a full reasoned reversal, with complete allocation and audit history.
- [x] Let Procurement prepare and view permitted bills and see payment-status summaries; reserve bill posting, VAT treatment, payment details, allocation and reversal to Admin/Accountant.

#### Explicit exclusions and readiness items

- [x] Do not add bank reconciliation, cash accounts, general-ledger postings, inventory valuation, VAT-return filing, refunds or FTA/MoF transmission in this increment.
- [x] Capture future UAE eInvoicing identifiers and structured-document references, but treat Accredited Service Provider selection/onboarding and Peppol transmission as a separate production-readiness integration.
- [x] Confirm annual revenue is below AED 50 million: appoint an ASP by 31 March 2027 and implement UAE eInvoicing by 1 July 2027.
- [x] Create and verify fresh pre-Increment 5 code/database backups before schema or workflow implementation.
- [x] Pass isolated apply/rollback/reapply, exact calculation, RBAC, four-eyes, PDF-retention, credit, allocation, reversal and authenticated HTTP tests.

### Increment 6 — Operating expenses and employee advances

- [x] Owner approved the recommended expense and employee-advance policies.
- [x] Employees can submit and view their own requests. Admin approves and a separate Accountant posts.
- [x] Retain receipt, invoice and advance payment evidence. Record exact VAT and AED amounts and require an invoice review for recoverable VAT.
- [x] Record employee reimbursements and linked expense credits with independent posting, balance limits and reasoned reversals.
- [x] Track advance settlement through posted expenses and recorded cash returns. Settlement is due ten calendar days after expected completion. Admin must record a reason to approve an overdue exception.
- [x] Verify restore points, isolated migration rollback and reapply, domain regressions and authenticated expense and approval workflows.
- [ ] Assign an Accountant for day-to-day posting and complete finance owner acceptance.
- [ ] Handle supplier refunds after full employee reimbursement in Increment 8.

### Increment 7 — Recognized gross profit and reconciliation

- [x] Owner approved the recognition basis and evidence rules. The first release covers final invoices on completed orders with evidence of point-in-time transfer.
- [x] Keep quotation estimates separate from recognized revenue, direct costs and gross profit. Invoices awaiting qualifying evidence or costs stay in the review queue.
- [x] An Accountant prepares entries and a separate authorized reviewer approves recognition and reversals. The record retains transfer evidence, source references, source AED values and audit events.
- [x] Reconcile recognized revenue and direct costs to their source documents. Credited invoices, credited or reversed costs, and discrepancies require review.
- [x] Verified isolated migration apply/rollback/reapply, domain tests, Accountant and Sales HTTP access, and the full local Phase 1–4 regression suite.
- [ ] Address shared or split direct costs and over-time recognition in Increment 9.

Reference for the policy discussion: [IFRS 15 revenue recognition overview](https://www.ifrs.org/issued-standards/list-of-standards/ifrs-15-revenue-from-contracts-with-customers/).

### Increment 8 — Supplier refunds and employee recovery

- [!] Finance owner to approve what evidence creates a recovery balance, permitted settlement methods and how refunds and reversals are recorded.
- [ ] Link supplier refunds and employee recoveries to the original posted expense and reimbursement. Prevent duplicate or excess recovery and retain correction history.
- [ ] Verify partial and full recoveries, balance reconciliation, permission boundaries and authenticated reversal.

### Increment 9 — Shared costs and over-time recognition

- [!] Finance owner to approve direct-cost allocation, progress measurement, evidence, rounding, cutover and any additional tax treatment for the intended scope.
- [ ] Add approved cost splits and recognition schedules with separate review for posting and corrections. Retain source links and cumulative totals.
- [ ] Verify split totals, period boundaries, duplicate prevention, credited or reversed sources and reconciliation to documents.

### Increment 10 — Finance reconciliation and owner acceptance

- [ ] Reconcile in-scope receivables, payables, credits, expenses, advances and recognition to their source documents and allocations. Record exceptions and resolutions.
- [ ] Assign Finance operators and confirm separation of duties and role access.
- [ ] Verify representative end-to-end balances with the Finance owner and record sign-off for the agreed release scope.

Exit gate: finance owner signs off every remaining document workflow, allocations and recognition results; all balances reconcile to source documents.

## Phase 5 — Engineering, projects and AMC contracts

Status: Increments 1–10 are available locally.

### Increment 1 — Service desk and dispatch

- [x] Admin can log tickets against an organisation, assign or reassign active Engineers, record escalations, and close or reopen work.
- [x] Engineers see their assigned tickets, acknowledge work, add notes and resolve tickets. Assignment changes and progress appear in the ticket history.
- [x] Optional per-ticket acknowledgement and resolution targets use Dubai time. The queue can show overdue tickets, and dispatch actions send internal notifications.
- [x] Verify isolated migration rollback and reapply, authenticated Admin and Engineer workflow, cross-assignee isolation and direct denial on selected commercial and finance routes.
- [ ] Assign the Engineer role to the staff who will handle tickets.

### Increment 2 — Site visits and service reports

- [x] The assigned Engineer can record a completed site visit on an in-progress ticket, with Dubai time, work notes and material quantities.
- [x] Retain up to three JPEG or PNG photos behind the ticket's access rules. Record the customer representative and supporting reference when acknowledgement was received.
- [x] Issue a fixed PDF at save time, retain its original bytes and SHA-256 digest, and add the visit to the ticket history.
- [x] Verify isolated migration rollback and reapply, authenticated photo upload and report download, cross-ticket denial, and sample PDF layout.

### Increment 3 — Engineering projects and customer assets

- [x] Admin can create projects, assign a lead, dispatch tasks and complete a project after all its tasks are done.
- [x] Engineers can see projects they lead or have tasks on. Their task lists and histories show only their own assignments.
- [x] Admin can register and retire tagged customer assets. Project links require the same organisation, and Engineers see assets through their permitted projects.
- [x] Verified isolated migration rollback and reapply, authenticated project and asset workflow, cross-assignee isolation, and cross-organisation link rejection.

### Increment 4 — Protected site-visit labour costing

- [x] Admin and Accountant can record effective-dated Engineer hourly rates in AED, with the reason or approval reference. No starter rates were added.
- [x] Calculate costs from recorded visit minutes and the rate effective on the Dubai start date. Flag missing rates and block overlapping recorded time for the same Engineer.
- [x] Retain the original rate and cost with the source visit. Corrections require a reasoned reversal and a replacement record.
- [x] Verify isolated migration rollback and reapply, exact decimal calculation, authenticated costing and reversal, and Engineer and Sales access denial.
- [ ] Consider project timesheets and profitability links in optional Increment 11.

### Increment 5 — AMC contract terms, coverage and renewals

- [x] Admin can save, confirm and cancel dated AMC terms, with a contract reference, service scope and optional included-visit allowance.
- [x] Cover the whole organisation or specific in-service assets. Engineers see the relevant operational coverage through tickets and assets they can already access.
- [x] Track upcoming and overdue renewal reviews. Each confirmed term can have one non-cancelled successor, with effective dates that follow the previous term.
- [x] Verify isolated migration rollback and reapply, term-date boundaries, asset ownership checks, Engineer isolation and the authenticated renewal workflow.

### Increment 6 — AMC visit allowance usage

- [x] Admin can apply a completed visit with an issued report to a confirmed term and view included, used and remaining visits.
- [x] Require the same customer, full visit within the term, and an explicitly selected covered asset for asset-only terms. One active allowance entry per visit prevents duplicate usage across terms.
- [x] Block usage above the allowance. A reasoned reversal restores the slot and preserves the original record.
- [x] Verify isolated migration rollback and reapply, allowance and coverage checks, Admin MFA workflow, Engineer access denial, and reversal history.

### Increment 7 — AMC subscriptions and billing schedules

- [x] Owner approved the first-release billing rules below.
- [x] Admin records an advance-billing schedule linked to a confirmed AMC term. An Accountant reviews each due period and prepares a draft from a dedicated, eligible sales-order line for the same customer. A separate authorized reviewer issues the invoice.
- [x] Verified anchored month-end dates, clipped final periods, retry without duplicate drafts, source reconciliation, and cancellation handling. A cancelled term blocks draft preparation and submission or issue of pending linked invoices. Previously issued invoices remain available for the existing correction workflow.

#### Approved first-release billing rules

- Support monthly, quarterly and annual schedules per confirmed AMC term, with billing in advance as the first-release default. Anchor periods to the original term start, retain its day for later months where available, and use the last day of a shorter month when needed. End the final period at the term end.
- Source each instalment from a dedicated approved service line on an eligible sales order for the same customer. The current invoice workflow requires a sales order and reserves invoice quantities against its lines. Finance must verify the line-to-period mapping, including any first or final partial period. Use the agreed line amount for that period. Raise missing or mismatched amounts for review and leave automatic proration for a later decision.
- Admin records the operational subscription linked to the AMC term. An Accountant reviews each scheduled item and can prepare one draft invoice through the existing workflow. Keep separate authorized issue approval and retain the link from each period to its invoice and any correction. Finance confirms the tax treatment and applicable dates before the invoice is issued.
- Cancellation stops future draft preparation. Route existing drafts to Finance for review and preserve issued invoices for the existing correction workflow. A renewal creates a separate schedule from the confirmed successor term and its eligible source order.

### Increment 8 — Billable visits and overages

- [x] Owner approved the first-release overage rules below. The Admin records an explicit customer authorization reference with the visit evidence.
- [x] Admin queues out-of-scope visits or visits beyond the included allowance. An Accountant uses the same approved sales-order line and invoice workflow as subscription billing.
- [x] Verified the exhausted-allowance check, same-customer and term validation, prevention of simultaneous included and billable classification, and release history after the linked invoice is abandoned or credited. Verified authenticated draft preparation and Engineer access denial.

#### Approved first-release overage rules

- Completed visits beyond the allowance or outside the agreed service scope can enter a review queue. Record the visit report, contract or coverage decision, the approved price, and customer authorization before Finance prepares a draft.
- Use an eligible sales-order service line and the same draft and issue approval workflow as subscription billing. Keep one active billing classification per visit. Moving an included visit into overage review requires a reasoned usage reversal first. Moving a billed visit requires Finance to review and correct the linked billing record.

### Increment 9 — Contract SLAs and escalation

- [x] Owner approved the SLA and escalation rules below.
- [x] Admin applies an effective contract policy to an eligible ticket. The applied version and original calculated targets are retained. The SLA job records each missed target and its notification recipients.
- [x] Verified calendar boundaries, weekends and holidays, pause and resume, reopen with remaining time, and duplicate prevention on a second escalation run.
- [ ] Configure recurring runs of `bin/escalate-service-sla.php` in staging and production and verify dispatch delivery.

#### Approved SLA and escalation rules

- Start with a configurable Dubai-time business calendar. Offer Monday–Friday, 09:00–18:00 as a template. Admin confirms each contract's working days, hours, holiday exceptions and priority-specific acknowledgement and resolution targets before activation. Leave unconfigured contracts on the existing manual ticket targets.
- Admin explicitly applies a confirmed, effective AMC policy to an eligible ticket. Verify the customer and covered asset for asset-only terms. Start both clocks at ticket intake, counting only configured business time. Keep the applied policy and calculated targets with the ticket. Changes to the contract policy apply to future tickets.
- The Engineer's acknowledgement stops the acknowledgement clock. Resolution stops the resolution clock. Admin can pause resolution while waiting for the customer, with a reason and recorded start and end times. Reopening resumes the same resolution clock with the time already used.
- Send one in-app alert per missed target to the assigned Engineer and configured dispatch recipients. Unassigned tickets alert dispatch only. Keep a manual escalation action and an overdue queue. Use a repeatable job with duplicate prevention. Set its production run interval during staging and operations setup.

### Increment 10 — Later customer acknowledgement and report addenda

- [x] Owner approved the acknowledgement and addendum rules below.
- [x] Engineers submit on their assigned ticket and Admin reviews and issues a numbered PDF addendum. Each issued document references the original report and can reference an earlier addendum it supersedes.
- [x] Verified submission after closure, review permissions, original PDF byte integrity, rendered addendum layout, scoped downloads and cross-assignee denial.

#### Approved acknowledgement and addendum rules

- The currently assigned Engineer may submit late acknowledgement or a correction against a specific issued report, including after closure. Admin reviews Engineer submissions and can also record verified evidence received directly.
- A late acknowledgement needs the customer representative, acknowledgement date, and supporting reference or evidence, such as a customer email reference or a signed service sheet. A correction needs a reason and the corrected detail. Record who supplied and approved the evidence.
- Issue a numbered, dated PDF addendum with the original report reference and the acknowledged or corrected details. Preserve the original PDF and any earlier addenda. A later correction can reference and supersede an addendum while retaining its history. Apply the same ticket access rules to the addendum and its evidence.

### Increment 11 — Optional project time and costing

- [~] Deferred from Phase 5 acceptance on 22 December 2026. Reopen if the owner wants project timesheets or approved labour costs to feed profitability. Any feed into recognized profit depends on the Finance allocation policy in Phase 4 Increment 9.
- [ ] If approved, add assigned time capture, Finance-only costing, overlap checks against site visits and traceable corrections.
- [ ] Verify minute and cost reconciliation and drill-down permissions, including that Engineers can see their time but cannot access protected rates.

### Increment 12 — Engineering access and owner acceptance

- [x] Run the authenticated Engineer acceptance matrix on a disposable database. Assigned ticket, project and asset lists, organisation search, operational AMC coverage, and scoped service report, photo, addendum and expense downloads passed.
- [x] Verified 39 protected requests were denied. Checks included cross-assignee requests, mismatched ticket/file links, protected commercial and finance pages, invoice PDF access, and call CSV export. Own employee expenses and advances remained accessible.
- [x] Record optional project time and costing as deferred.
- [ ] Repeat the access matrix on the release package in staging.
- [!] Assign the intended Engineer and Accountant users. The local database currently has no active users in either role.
- [!] Rehearse the real-user workflows and record owner acceptance. Include ticket dispatch, site visit and report review, project tasks, asset coverage, AMC entitlement and billing handoff. Configure recurring SLA escalation during staging.

Acceptance evidence: `tests/phase5-acceptance-http.ps1` and its local-only fixture `tests/prepare-phase5-acceptance.php`.

Exit gate: the owner accepts the included operational workflows and the access checks show no unauthorized commercial or finance exposure.

## Phase 6 — Reports, commissions and integrations

Status: The verified local scope is available for UI/UX review. Increment 1 definitions are approved. Increment 2 sales, procurement and service reports are available locally. Finance reports depend on Phase 4 reconciliation and owner acceptance. Increment 3 is drafted for approval. Increments 4–7 await provider and workflow decisions. Increment 8 has a verified local SLA runner and awaits staging scheduling. Increment 9 has a verified local SLA health check and awaits staging alert delivery. Keep these outstanding checks open while the UI/UX review proceeds.

| Increment | Status at UI/UX handoff | Scope and decision | Completion check |
| --- | --- | --- | --- |
| 1 — Metric definitions | [~] Owner approved definitions. Finance and Operations acceptance remains open. | Owner approves the source, formula, dates, currency, scope and treatment of reversals for each sales, procurement, profit, collection and performance metric. | Finance and operations can reproduce the agreed sample figures from source records. |
| 2 — Reports and exports | [~] Operational reports verified locally. Finance reporting awaits reconciliation. | Build permission-filtered views for approved metrics. Depends on Increment 1 and the reconciliation of each report's source workflow. | Totals match the source, and filters, drill-downs and exports preserve record and field access. |
| 3 — Commissions | [!] Policy drafted. Owner decisions and Finance verification remain open. | Approve eligibility, trigger events, rates, reversals and reviewer roles before implementing calculation and approval. | Reproduce agreed sample payouts and verify credits, reversals, duplicate prevention and access. |
| 4 — Email | [!] Provider, sender and trigger decisions pending. | Choose provider, approved senders and send triggers. Add audit, retries and credential rotation. Depends on Increment 8 for scheduled or retried sending. | Test delivery, failures, retries and duplicate suppression using approved addresses. |
| 5 — WhatsApp | [!] Provider and messaging policy decisions pending. | Approve provider, consent process, templates and opt-out handling. Depends on Increment 8 for scheduled or retried sending. | Verify consent and opt-out enforcement, delivery records, failed sends and duplicate suppression. |
| 6 — Calendar | [!] Provider and sync decisions pending. | Choose provider, sync direction, record ownership and conflict rules. Depends on Increment 8 if using background sync. | Verify updates, cancellations, conflicts and privacy of assigned records. |
| 7 — Accounting integration | [!] Target system and reconciliation pending. | Finance approves target system, document mapping, tax fields, posting direction and correction rules. Depends on Phase 4 reconciliation and Increment 8 for queued exports. | Retry without duplicates and reconcile exported documents, corrections, amounts and failures. |
| 8 — Scheduled automation | [~] SLA runner verified locally. Staging schedule pending. | Add job scheduling, retries, failure visibility, run history and safe job ownership. Build before any integration that depends on background processing. | Verify retry limits, duplicate prevention, missed runs and restart recovery in staging. |
| 9 — Monitoring and alerts | [~] SLA health check verified locally. Staging alert delivery pending. | Assign owners and thresholds for job failures, backups and integration incidents. Depends on the relevant jobs and integrations. | Trigger and clear sample alerts, show last successful runs, and verify escalation reaches the assigned owner. |

### Increment 1 — Approved report definitions

- [x] Map the proposed measures to existing workflows and record worked examples.
- [x] Owner approved the definitions on 22 December 2026.
- [ ] Finance and Operations reproduce the approved examples from source records.
- [ ] Confirm each source workflow is reconciled before building its report in Increment 2.

Use Dubai business dates. Date filters include both selected calendar dates. For timestamps, include local midnight on the first day through the instant before local midnight following the last day. Show the date basis on every report and export. Period activity uses the date specified for each metric. Current balances, pipeline and delivery backlog show the state at report run time and display that timestamp. Historical ageing is outside this increment.

Calculate amounts using the workspace's decimal precision. Group totals by stored document currency and use stored AED recognition amounts for recognized profit. Apply existing record and field permissions before aggregation, including totals and counts. Apply the same scope to drill-downs and exports. Finance measures require the appropriate finance or profitability permission, and operational performance exports contain only fields the user can already access on the source records. Flag inconsistent or incomplete records for authorized reviewers and show which totals exclude them.

| Area | Source, formula and date basis | Corrections and scope |
| --- | --- | --- |
| Sales | Count sales orders first confirmed in the period and sum their stored gross order totals by currency using `sales_orders.confirmed_at`. Show confirmed-order cancellations as a separate count and value using `cancelled_at`. Show current open opportunity counts by configured stage. | A draft cancellation contributes zero. A confirmed order later cancelled remains in the original confirmation period and appears in the cancellation period. A confirmed replacement is a separate event. Apply sales order and opportunity record scope to their respective measures. |
| Procurement | Count distinct goods receipts by `received_date`. Show current undelivered quantities for Issued and Partially Delivered POs by PO line. Use the current issued snapshot quantity less receipt quantities recorded against the order and line, following `PurchaseOrderService`. | Exclude Draft, Cancelled and Fully Delivered orders from the backlog. Retain goods receipt history across revisions and count each receipt once. Show quantities by line without a combined total across items or units. Apply procurement record scope. |
| Customer collections | Group gross receipts posted, receipt reversals and net receipt activity by currency using `customer_receipts.posted_at` and `reversed_at`. Net activity is posted amounts less reversed amounts. Show current unapplied posted receipts separately. | A reversal contributes in its own period, including when the original was posted earlier. An allocation or allocation release changes invoice balances and unapplied cash without adding a cash movement. Use `CustomerReceiptService` for allocation and unapplied balances. |
| Receivable and payable ageing | Include positive customer invoice balances in Issued or Part-paid status and positive vendor bill balances in Posted or Part-paid status. Use `CustomerReceiptService::invoiceOutstanding` and `VendorFinanceService::billOutstanding`. Group by currency and by days past due on the Dubai report date: not yet due or due today, 1–30, 31–60, 61–90, 91+ and missing due date. | Released receipt allocations, reversed payments and credits follow the source workflow's balance rules. Keep unapplied customer receipts and supplier advances separate from document balances. Exclude terminal and zero-balance documents from ageing. |
| Recognized gross profit | Use stored AED revenue and direct cost from `profit_recognitions`, filtered by `recognized_date`. Gross profit is total revenue less total direct cost. Margin is gross profit divided by total revenue, displayed as unavailable when revenue is zero. | Include Recognized and Reversal requested records that pass `ProfitRecognitionService::issues`. Exclude Reversed records and surface pending reversals or source exceptions to authorized reviewers. Label the result as the current approved view of the selected dates. Keep quotation estimates outside this measure. |
| Service performance | Count tickets created in the period. Calculate separate SLA percentages for acknowledgement and resolution. For each, the denominator is tickets with a configured target and an actual completion timestamp in the selected period. The numerator is the subset completed on or before the effective due time. Count completed visit reports by `service_visits.started_at` and sum their elapsed durations. | Use the ticket's current recorded acknowledgement and resolution with `ServiceTickets::targetState`. Show paused and unconfigured open work separately from completion rates. Reopened tickets follow the current recorded resolution state. Count each issued visit report once, including when it has addenda. Elapsed visit time excludes rates and labour costs. |

Worked examples use synthetic figures. Reproduce them with the equivalent source records during acceptance.

| Area | Source records and expected result |
| --- | --- |
| Sales | Confirm an AED 500 order and a USD 200 order in November. Cancel the AED order in December. November shows two confirmations and separate AED 500 and USD 200 gross totals. December shows one AED 500 cancellation. |
| Procurement | Issue a PO line for 5 units and record receipts of 1 and 2 units against it. The period shows two receipt records and the line shows 2 units still to deliver. |
| Customer collections and ageing | Post an AED 700 receipt in November and allocate AED 600 to an AED 1,050 invoice. November receipt activity is AED 700, the invoice balance is AED 450, and unapplied cash is AED 100. Reverse the receipt in December with the invoice still open. December net activity is negative AED 700, the invoice balance returns to AED 1,050, and unapplied cash is zero. |
| Payables | An AED 840 posted bill with an AED 300 posted payment allocation and an AED 100 posted credit allocation has AED 440 outstanding. At 10 days past due it appears in the 1–30 bucket. |
| Recognized profit | AED 1,000 recognized revenue less AED 420 direct cost gives AED 580 gross profit and a 58% margin. An approved reversal removes the entry from the current approved totals. |
| Service performance | Two of three completed acknowledgements with configured targets met their due times, yielding 66.67%. An open paused ticket and an acknowledgement without a target sit outside that denominator. Two completed visits of 35 and 45 minutes total 80 minutes. |

### Increment 2 — Reports and exports checklist

- [x] Sales activity and current pipeline. `sales-report.php` is available under Sales. Isolated HTTP checks reproduced the November confirmation totals and December cancellation, verified the replacement and draft-cancellation treatment, and exercised Dubai date boundaries, pipeline stage counts, source links, scope parity in CSV and Engineer access denial. The local business database currently has no sales orders or opportunities, so the figures were verified with test records.
- [x] Procurement delivery activity and backlog. Open Procurement → Procurement report. Isolated HTTP checks reproduced two goods receipts and two units remaining from five ordered, including receipts across PO revisions. Verified Dubai date boundaries, current backlog exclusions, exception handling, CSV and access denial.
- [x] Service performance. Open Engineering → Service performance. Isolated HTTP checks reproduced a 66.67% acknowledgement rate, a separate 50% resolution rate and 80 minutes across two issued visits. Verified assignment scope, paused and missing targets, visit addenda, source links and CSV access. The local business database currently has no purchase orders, goods receipts, service tickets or site visits, so both reports were verified with test records.
- [!] Customer collections, finance ageing and recognized gross profit. Reconcile the supporting ledgers and applicable exceptions under Phase 4 Increment 10 before exposing Finance totals. The local business database currently has no in-scope invoices, customer receipts, vendor bills, supplier payments or recognition entries, and no active Accountant is assigned for owner acceptance.

### Increment 3 — Proposed sales commission policy

- [x] Draft eligibility, calculation, correction, access and acceptance rules using the existing sales order, invoice and receipt workflows.
- [!] Owner approval required for the rules, eligible recipients, initial flat percentage and first eligible order confirmation date.
- [ ] Finance verifies receipt allocations, releases and credits under Phase 4 Increment 10 before commissions are used with business records.
- [ ] Implement and verify calculation, approval and export on isolated records after approval.

**Eligibility and attribution.** Start with one eligible Sales recipient per completed order, using the order's assigned user at confirmation. Capture the recipient and the approved rate version as of confirmation. Queue missing assignments, missing rates and inconsistent source records for Finance review. Record approved attribution corrections with a reason and reviewer. Apply the policy prospectively from the approved Dubai confirmation date. First-release calculations cover AED orders and their AED issued invoices. Include invoiced advance, progress and final amounts when collected against the completed order. Leave split attribution, tiered rates and foreign currencies for a later owner decision.

**Calculation and period.** Earn commission on positive allocations of posted customer receipts to eligible invoices, excluding unapplied cash. Use the latest of order completion, receipt posting and allocation timestamps as the earning date. Use the invoice's stored net amount divided by its stored gross amount to apportion collections to their VAT-exclusive basis. For each invoice, calculate target commission as cumulative eligible gross allocations × invoice net ÷ invoice gross × locked commission rate. Round the final amount to two decimal places using half-up rounding. Record the difference between that amount and the prior recorded target so that multiple receipts do not create rounding drift. Use monthly Dubai periods. Hold inconsistent allocations and nonpositive invoice gross for review.

**Corrections.** Before approval, refresh draft totals from the current receipt and credit records. After approval, keep approved batches intact and record linked adjustments in the next open period. A receipt reversal or released allocation reduces the original earnings once, including when both are recorded for the same allocation. A full invoice credit releases the eligible balance. Allocating the same cash to another eligible invoice creates a new earning event for that invoice. Use the original policy version and recipient for linked reversals. Carry a negative approved balance into later commission batches for owner review.

**Review and export.** An Accountant prepares the batch. A different authorized approver reviews the earning and correction records and locks the batch. Use dedicated commission permissions. Sales users see their own approved statements. Finance preparers and approvers see the records allowed by their role. Exports follow the same rules. An approved batch exports a reference and totals for manual payment processing. The first release does not initiate payments.

Worked examples use an illustrative 2% rate for verification.

| Case | Expected result |
| --- | --- |
| Partial collection | An AED 1,050 gross invoice with AED 1,000 net receives an AED 420 allocation. Eligible net is AED 400 and commission is AED 8.00. A later AED 630 allocation increases cumulative commission to AED 20.00, adding AED 12.00 in the later period. |
| Collection before completion | A posted, allocated advance stays pending until the order is completed. The order's completion date determines the earning period when it is later than posting and allocation. |
| Credit, reversal and reallocation | A full credit releases both allocations after batch approval. The adjustment is negative AED 20.00. A later receipt reversal or rerun does not duplicate the adjustment. Reallocation to another eligible invoice is evaluated against that invoice's policy and recipient. |
| Rounding and duplicate prevention | Three AED 0.19 allocations on a zero-tax invoice at 2% reach AED 0.01 cumulative commission. Re-running a batch or retrying its export preserves the same total and references. |
| Reviewer and Sales access | The preparer cannot approve their own batch. Each recipient sees only their own approved statements and export rows. |

### Increment 8 — Scheduled automation readiness checklist

- [x] Added `bin/escalate-service-sla.php --dry-run` to count tickets eligible for the next batch. An isolated check counted two eligible tickets and excluded paused, already alerted, on-time and unconfigured tickets without writing alerts or notifications. The local business database returned zero eligible tickets.
- [x] Added and verified a local CLI runner for SLA escalation. It keeps the last 100 attempts and last successful run in a private directory, prevents overlapping scheduled runs, allows three attempts with a five-minute cooldown after a failure, and counts an interrupted run toward that limit. An operator can resume an exhausted job after investigating. Isolated CLI checks exercised restart, cooldown, retry limits and manual recovery. The first scheduled test run produced one alert and one notification. A repeat produced neither again.
- [ ] Define the staging scheduler account, run interval and dispatch recipients with Operations before enabling recurring execution.
- [ ] Verify missed-run and failure handling in staging before enabling production schedules or provider integrations.

For each environment, set `DT_JOB_STATE_DIR` to a dedicated existing directory outside the web root that the scheduler account can write. Use `php bin/escalate-service-sla.php --scheduled` for recurring runs, `--status` to see recorded attempts and `--resume` to restart after the retry limit. Use the same directory for all scheduled invocations for that environment. The scheduler interval and recipients still need staging verification.

### Increment 9 — Monitoring and alerts checklist

- [x] Added a read-only SLA health check for the latest attempt and last success. Isolated CLI checks covered first run pending, healthy, failed attempts, exhausted retries, overdue success, overdue in-progress run, future timestamps and recovery. Verified that checks do not connect to the business database or change job history.
- [ ] Assign the staging monitoring owner, agree the threshold, and verify alert delivery, repeat suppression and recovery notification.
- [ ] Define backup and integration health checks when the corresponding staging jobs are available.

Use `php bin/escalate-service-sla.php --health MINUTES` with the runner's `DT_JOB_STATE_DIR` and the approved maximum age in minutes. JSON timestamps are UTC. Exit code `0` means healthy, `1` means the job needs attention, and `2` means the check could not read or interpret its configuration or state. Staging must supply the threshold and route alerts and recovery notices to the assigned Operations owner.

Exit gate: reports reconcile to source ledgers and integrations pass retry, idempotency, audit, privacy and credential-rotation checks.

## UI/UX and structural review

- [x] Identify the local review entry points. The Dashboard and the primary workflow pages use the shared layout in `lib.php` and `assets/style.css`. The local sign-in page is reachable.
- [x] Capture the first structural change. Centralize existing administration and module configuration behind one Settings entry. Keep routine work accessible from its module.
- [x] Owner approved the proposed Settings layout, including administrator Company Settings.
- [x] Prepared the [shared layout preview](shared-layout-preview.html) for owner review. It groups daily work by module, keeps Settings in one place and demonstrates the dashboard, header, breadcrumbs and mobile menu with sample data.
- [x] Revised the shared layout preview after owner feedback: one main dashboard, module dashboards with clickable metrics, an expanded module submenu with feature buttons, and smaller typography based on the supplied dark UI kit. Settings opens its approved configuration areas. Preview counts use sample records.
- [x] Applied the navy and white palette to both previews. Verified clickable breadcrumbs, sidebar collapse and expand, and mobile navigation in Edge.
- [x] Owner approved the revised navigation and palette and requested a higher-quality dashboard.
- [x] Roll out live module dashboards, active-module submenus, linked breadcrumbs, a collapsible navigation rail and grouped Settings.
- [ ] Review the shared layout first. Cover sidebar grouping, mobile navigation, search, quick create, account menu, breadcrumbs and the dashboard. Check the header and navigation states highlighted in the earlier interface screenshot.
- [ ] Walk through the selected modules with the owner. Review list and detail layouts, filters, form labels, status and next-action visibility, field validation, confirmation messages, empty states and mobile tables. Include keyboard navigation and visible focus.
- [ ] Implement agreed changes in small increments. For any structural change, record affected modules, roles, existing records and downstream workflows. Apply the roadmap's restore-point and migration checks when a schema change is required.
- [ ] Review the revised flows locally with the owner and confirm the build and workflow scope for formal acceptance testing.

### Dashboard, HR and combined access

- [x] Update the local dashboard with the approved navy and white palette, clickable KPIs, and permission-filtered module shortcuts. HR has its own overview and navigation for Employees, Payroll runs and Salary certificates.
- [x] Port employee profiles, bank accounts, dated salary structures, protected document uploads and downloads, payroll generation and approval, payslips and salary certificates from DT Desk into the workspace.
- [x] Let Admin select multiple roles during account creation and adjust them under Roles & permissions. Confirm that Accountant plus Procurement grants invoice access and purchase order creation, and that Admin can manage HR.
- [x] Apply the local migration and provision the disabled HR account with only the HR role. Check generated PDF files, proration, repeat generation, and signed-in route access with temporary accounts.
- [ ] Set an initial password and enable the HR account for the owner walkthrough.
- [ ] Review the payroll and certificate outputs against DT Desk samples before production use. Include effective salary dates, approved-run retention, document upload limits, and each role used in day-to-day work.
- [ ] Confirm whether historical DT Desk employee and payroll records should be imported. The local HR module starts with an empty employee register.

### User and role administration

- [x] Owner approved the role list. Usman remains Admin. Maham will have HR. Vishal will have Sales (own records) and Helpdesk / Engineering (assigned tickets).
- [x] Add editing for display name, sign-in email or username and multiple assigned roles to the selected account under Manage users in the local preview.
- [x] Add the scoped roles and the ability for authorized Sales users to issue their own quotations and generate a PDF. Preserve the existing approval workflow for other users and purchase orders.
- [ ] Apply the role migration and confirm the account assignments through Manage users before rollout. Keep the reserved HR account disabled pending a separate decision.

### Navy and gold dashboard preview

- [x] Build a separate local preview with Manrope, fixed navy and gold interface colours, a live dashboard, and responsive cards. Keep existing routes, data queries and permissions.
- [x] Verify the populated and empty card layouts with test records in Edge, including a 390-pixel viewport.
- [x] Owner approved the dashboard and palette. Restored desktop sidebar icons and verified expanded, collapsed and mobile navigation in Edge. Promoted the approved design to the regular local workspace.
- [ ] Publish the approved design to the hosted application when its deployment target and access are available.

### Module dashboards

- [x] Build the CRM dashboard in a separate local preview using existing records and permissions. Link its metrics, follow-ups, tasks and organisations to the corresponding screens.
- [x] Owner approved proceeding from the CRM preview to the remaining module dashboards.
- [x] Sales dashboard local preview. Show open opportunities, quotations and sales orders.
- [x] Catalogue dashboard local preview. Show active products and services and price lists.
- [x] Procurement dashboard local preview. Show active vendors, supplier quotations and purchase orders.
- [x] Finance dashboard local preview. Show customer invoices and receipts, vendor bills and supplier payments, expenses and employee advances.
- [x] Engineering dashboard local preview. Show service tickets, projects, customer assets and AMC contracts.
- [x] Human resources dashboard local preview. Show employee records, payroll runs and salary certificates for Admin and HR. The server denies direct requests from staff without either role.
- [x] Check all six previews in Edge at desktop and phone widths. Follow links available in the current database and verify the regular workspace still serves the preceding overview pages.
- [ ] Review the remaining local previews with the owner. Confirm any requested metric that needs new data before adding it.
- [ ] Obtain explicit approval before promoting a module dashboard to the live application. Verify direct access to HR payroll and salary screens and downloads before the Human resources rollout.

### First UI/UX increment — Centralize existing settings

**Visual reference.** Use the Expansion Research Tool's shared app shell and Settings panel as the design reference for DubaiTech. Its navy surfaces, blue active states, rounded section tabs and cards, clear spacing, and responsive menu give us a pattern for the PHP workspace. The Odoo screenshots provide the information structure. One Settings entry leads to General settings and module sections with smaller groups such as Pricing or Quotations & Orders. Keep the first change within the existing PHP and CSS application.

| Proposed section | Existing controls to surface | Decision for mixed screens |
| --- | --- | --- |
| General → Users & Access | Staff accounts, roles and permissions, teams and assignments, and administrator MFA recovery | Keep personal preferences under My Account. Offer Audit Logs under a separately labelled administration group for authorized roles. |
| General → Company Settings | Administrator company profile covering legal name, registered address, contact email and phone, brand display name, logo and VAT registration number (TRN) | The preview groups these fields. A shared editable profile requires a separate implementation increment. VAT codes and rates belong in Finance. |
| General → Document Numbering | Existing document-number sequence editor | Keep one editor for shared sequences. Link from the relevant module group when useful. |
| CRM → Pipeline | Opportunity stage configuration | Keep leads, opportunities, organisations and follow-ups in CRM. Keep the reconciliation queue available as an administration tool for CRM data review. |
| Sales → Catalogue & Pricing | Catalogue categories and price list administration | Keep product browsing and price-list viewing available to current roles. Provide an authorized Settings link to the existing price-list page without widening manage access. Keep quotations and sales orders in Sales. |
| Procurement → Purchase Orders | Link to purchase document numbering in the shared editor | Record existing PO approval, amendment and receipt controls for review. Purchasing transactions stay in Procurement. Existing workflow rules stay enforced as they are. |
| Finance → Policies | Currencies, VAT codes and exchange rates, including current draft and approval controls | Keep invoice, receipt, vendor bill, supplier payment and recognized profit work in Finance. |
| Engineering & AMC → Service Policies | Existing SLA policy management from the eligible contract context. Review an authorized link to the labour rate controls on the existing costing screen. | Keep ticket-specific SLA actions, active contracts, project assets and cost review on their operational pages. Include a Settings link only when it can carry the required context. |
| Expenses & Advances | Keep the existing expense, reimbursement and advance workflows in Finance | Record future configuration topics in the plan. Show a Settings group when there is an actual existing control to link. |

**General → Users & Access → Manage Users → User.** Use a short Users & Access landing section with a Manage Users link, followed by the staff account list and a focused selected-user view. Use display name, login, assigned roles and the existing active/inactive status. Keep account creation available from the list. Group the selected user's existing controls into Account, Access & Teams, and Security. Link to the existing role matrix for role definitions and scope, and to Teams for membership management. Keep admin password resets and MFA recovery behind their existing permissions. Personal password changes and MFA setup stay in My Account. Email invitations, employee/contact record linking, preferences, calendar settings, API keys and per-device session management are reference ideas for later review.

**Finance → Taxes & Currencies.** Start with Taxes (existing VAT codes) and Currencies & Exchange Rates (existing currency setup and rate preparation/approval). Keep customer invoices, receipts, vendor bills, supplier payments and reports in Finance's working navigation. Capture fiscal localization and opening balances, default taxes and rounding, invoice terms and document options, payment methods, automatic exchange rates, bank import, fiscal periods and reporting controls as topics for later review. They do not change the approved finance policies for this pass.

**Engineering & AMC → Service Desk configuration.** Keep the ticket queue and Service Performance report within the module. Make the existing contract SLA editor discoverable from Settings through the authorized AMC term flow. A module-level Configuration shortcut can point to the same destination if needed. Keep policy versions, business hours and holidays, acknowledgement and resolution targets, and dispatch recipients with the AMC contract policy. Applying, pausing or resuming an SLA stays on the ticket. Helpdesk-specific team visibility, automated routing, email intake, canned replies, customer portals and additional report measures are topics for later review. The existing role and assignment scope governs every ticket view.

**Settings notes for later review.** General settings topics include company details, languages, document branding, email, and identity integrations. CRM topics include lead qualification, assignment and scoring. Sales topics include quotation validity, templates, discounts, pricing visibility, order locking, signatures, invoicing and commissions. Procurement topics include approvals, order locking, matching, units and receipt reminders. Expenses topics include categories, payment methods, reimbursement policy and OCR. The Employees and Payroll screenshots illustrate where working hours, presence, skills, contract and permit reminders, time off and WPS configuration could fit if those features are scoped later. These screenshots record design and policy questions. This increment surfaces only controls already implemented and editable. It introduces no new configuration values or default changes.

**Implementation and review checklist**

- [x] Inspect the reference app's shell, typography, palette, responsive navigation and grouped Settings panel. Match the supplied Odoo General, CRM, Sales, Purchase, Employees, Payroll and Expenses examples against current DubaiTech routes.
- [x] Review the supplied Accounting, General → Users, Manage Users, user detail, and Helpdesk configuration and reporting examples. Record the proposed paths and which actions belong inside each module.
- [x] Prepare the [local Settings preview](settings-preview.html) with sample data for the first navigation walkthrough. Open the HTML file directly.
- [x] Owner approved General → Users & Access → Manage users → selected account. Added the requested administrator Company Settings section to the General preview.
- [x] Owner approved Company Settings and the proposed CRM, Finance and Service Desk groupings.
- [x] Deliver administrator Company Settings with a stable issuing company, editable details and immutable, audited revisions for company identity and branding. Use the existing quotation identity and logo as the initial defaults. Show the finance base currency as read-only.
- [x] Use the saved company profile on new quotation drafts. Preserve per-quotation overrides, existing quotation payloads, and issued PDF bytes. Render the selected profile's logo and colour on newly approved quotation PDFs.
- [x] Verify the profile route and quote defaults with signed-in test roles. Test stale-write protection, logo removal, change auditing and frozen quotation identity with isolated data.
- [x] Apply the saved primary and secondary brand colours to the shared layout. Use the current company logo in the navigation bar on a transparent background. Verify colour changes and logo upload/removal on an isolated local copy and check desktop and narrow layouts in Edge.
- [ ] Ask the owner to review the initial company values. The registration ID field is blank and the seed uses the existing quotation address, email and phone. Confirm preferred values before production.
- [x] Add a single permission-aware Settings entry. Place existing controls within their agreed headings. Replace configuration-only sidebar links once their Settings destinations are reachable. Keep the existing URLs and forms so bookmarks, approval checks and audit events still work.
- [x] Verify the six new module dashboards, the existing HR dashboard navigation, Settings sections, Manage Users and selected account views through signed-in local HTTP requests. Verify desktop collapse and the narrow-screen sidebar in Edge. Confirm restricted HR access and combined Accountant and Procurement access.
- [ ] Walk through the new navigation with the owner and test configuration writes and approvals on isolated data before production.

**Reference screenshots.** The owner supplied General Settings, CRM, Sales, Purchase, Employees, Payroll, Expenses, Accounting, Users list and detail, and Helpdesk navigation, configuration and reporting. Request further screenshots only when another module decision needs them.

### Accounting, shared business partners and document identity

**Owner requirement.** Accounting is the main entry for Customers and Vendors. CRM, Sales, Procurement, Expenses and Service reuse the same person or company by stable ID within existing permissions. One organisation can buy from DT and sell to DT. Company Settings owns DT's own legal identity and branding. The following increments cover the supplied customer directory, partner tabs and company screens.

**MVP delivery order**

- [ ] **1. Map and reconcile existing records.** Start with `crm_organizations`, its legacy customer link, contacts and locations. Inventory vendor IDs used on POs, supplier names on expenses and document snapshots. Retain legacy IDs and source values. Rehearse an additive, repeatable migration on a restored copy. Queue ambiguous matches for review, including organisations with similar names or shared contact details. Reconcile record counts, links and financial balances before cutover.
- [x] **2. Deliver administrator Company Settings.** The local profile includes legal and display names, registration ID, upload/replace/remove logo, brand colour, structured address, contact details, email domain and VAT registration. The base currency follows Finance settings. Owner verification of the seeded details is listed above.
- [ ] **3. Deliver a shared partner directory.** Accounting → Customers and Accounting → Vendors are filtered views of the same directory. Support companies and individuals, multiple named contacts, registered/billing/delivery addresses, tax registration status and TRN where applicable, phone, email, website, language, tags, reference, industry, company registration ID and internal notes. Show name, email, phone, activity and country in the searchable directory. An authorized buyer can find an existing customer and add its supplier role in the PO workflow. Keep sales and purchasing defaults independent. Shared lookup must respect record scope, including search results.
- [ ] **4. Connect the documents.** New quotations already capture a company profile revision. Extend document identity to the remaining families and add a deliberate refresh action where appropriate. Inventory every business document, creation path, screen, print/PDF, export and shared copy. Use one mapping of DT and partner fields. Include legal names, relevant address and contact, phone, email and applicable registration details, plus DT branding on DT-issued documents. Preserve original vendor documents. Capture the selected identities on drafts, support deliberate refresh before issue, and retain the exact approved version including its logo on issue/posting. Preserve legacy document values and original files when links are missing.

| Document family | Parties and context to verify |
| --- | --- |
| Customer quotation, sales order, customer invoice and credit note | DT as seller, customer as buyer, selected billing and delivery contacts. Carry the approved order or invoice context into downstream documents. |
| Customer receipt and refund | DT and payer/payee, payment reference and the linked invoices or credits, including multiple allocations. |
| Supplier quotation, PO, purchasing receipt, vendor bill and credit | DT as buyer or recipient, supplier as seller, delivery location and original supplier reference where applicable. |
| Supplier payment and remittance | DT as payer, supplier as payee and allocated bills or credits. |
| Expense, reimbursement and employee advance | Link the merchant to the shared directory where applicable. Record employee claimant, advance recipient and reimbursement payee separately. |
| Service and AMC billing, and other shared outputs | Trace the customer, service location and invoicing party through to each generated document. Record all remaining outputs and their applicable fields during inventory. |

- [ ] **5. Accept the MVP end to end.** Create a company once in Accounting, invoice it, record a receipt, reuse it as supplier on a PO and bill, record supplier payment and select it as merchant on an employee expense. Verify the same partner ID throughout and the correct parties on each output. Change DT's logo and the partner's address, then compare a new document and an issued reprint. Exercise individual partners without a TRN, restricted roles and historical records with incomplete details.

**Final delivery after the MVP**

- [ ] **Sales & Purchase tab.** Salesperson, buyer, separate payment terms and methods, pricelist, supplier currency, receipt reminders, fiscal position, partner reference, industry and contract-specific SLA links. Define how defaults apply to new transactions.
- [ ] **Accounting tab.** Restricted bank details, receivable/payable account mappings, invoice tax ID, bill auto-post policy, follow-up interval and status, responsible person, next reminder, manual/automatic reminders and journal-item links. Tie automation to approved posting and communication policies.
- [ ] **Partner activity and history.** Permission-aware links to opportunities, sales, invoiced and outstanding amounts by currency, purchases, meetings and tickets. Include contact creation and field-change history, activities, internal notes, attachments, followers, timeline search, messaging and WhatsApp subject to integration decisions. Include list/card views, configurable columns, activity indicators and custom properties.
- [ ] **Companies and branches.** Company list with linked partner identity, branch hierarchy and branch-specific document details. Confirm additional issuing entities before enabling company switching. Track electronic invoicing identifiers such as the Peppol endpoint independently of the TRN.

## Feature and workflow testing queue

Finalize this queue after the UI/UX and structural review. Use isolated test data for scripted checks and an approved staging copy for real-user acceptance. Record the intended role, starting data, expected outcome, actual result and any issue for each approved flow. `docs/TEST_PLAN.md` holds supporting test evidence.

| Workflow to confirm | Candidate end-to-end scenario |
| --- | --- |
| CRM and sales | Organisation and contact → follow-up or opportunity → quotation approval and revision → sales order confirmation. |
| Procurement and Finance | Supplier quotation → PO approval and issue → partial and final delivery → bill and payment allocation. |
| Customer billing | Order → invoice → partial receipt and allocation → correction or reversal → reconciled balance. |
| Engineering and service | Dispatch → assigned ticket → SLA acknowledgement and resolution → visit report → owner review. Include AMC allowance or billing handoff if in scope. |
| Reports and access | Reconcile figures and exports against source records. Verify that each intended role sees its own permitted records and actions. |
| Operations readiness | Rehearse backup and restore. Verify staging job schedules and alert recovery for the automation included in the release. |

## Delivery rules

- [x] Preserve existing business records and historical JSON snapshots.
- [x] Use small, reversible migration/workflow increments.
- [x] Back up and reconcile before and after every schema increment.
- [x] Test migrations on an isolated restored database before local application.
- [ ] Repeat the same process in staging before production.
- [ ] Never infer unknown financial facts or merge ambiguous organisations automatically.
- [ ] Do not combine unrelated security, UI and financial-semantic changes in one release.
- [ ] Record owner decisions before implementing policy-dependent workflows.

## Resume point

Start with the owner's first UI/UX or structural change. Record its agreed scope here before implementation. Verify a fresh restore point before a schema change. Close each increment by recording the checks that passed and marking deferred scope. Begin formal feature and workflow testing after the owner reviews the revised flows.
