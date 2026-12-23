# Phase 4 Status — Procurement, Finance and Profitability

Status authority: delivery status is governed by `IMPLEMENTATION_ROADMAP.md`. This document records supporting implementation and test evidence.

## Increment 1 — Finance calculation and policy foundation

Completed locally on 17 December 2026.

- Recommended finance policies were explicitly approved by the owner.
- The workspace boundary is an operational finance subledger, not a statutory general ledger.
- Migration `20261218_009_finance_foundation` adds currencies, exchange rates, VAT codes and immutable finance-policy events.
- `Decimal` performs exact string-based base-10 calculations without binary floating point.
- `FinancePolicyService` validates exact rates, supports Draft-to-Approved locking, Approved-only dated lookup and exact VAT calculation.
- AED is the only base currency. AED, USD, EUR and GBP are active policy records.
- UAE policy codes are Standard 5%, Zero-rated, Exempt and Out of scope.
- An Accountant role has controlled settings, rate-approval and finance-audit permissions. Admin retains the same permissions.
- The Finance policy-settings interface is available to permitted users.
- No exchange rates, invoices, bills, receipts, payments, postings or balances were fabricated.

## Verification evidence

- Pre-change code and database restore points were created outside the web root.
- Migration applied, rolled back and reapplied on an isolated restored database.
- Exact addition, subtraction, multiplication, division, half-up rounding and VAT checks passed.
- Exchange-rate Draft creation, approval, Approved-only lookup and event audit checks passed.
- All earlier Phase 1–3 CLI regression suites passed after the change.
- All 104 non-vendor PHP files passed syntax checks.
- Database reconciliation remains clean; the eight owner-review CRM cases are unchanged.

## Next policy gate

## Increment 2 — Purchase orders, deliveries and commitments

Completed locally on 18 December 2026.

- Supplier quotations now have immutable revisions and explicit Draft/Submitted/Approved/Returned control.
- All five legacy supplier quotations were preserved as Draft revision 1 and require explicit approval.
- Purchase orders can originate only from the current approved supplier-quotation revision.
- POs permanently snapshot supplier identity, lines, VAT, currency and terms.
- PO creators cannot approve their own orders.
- Immutable GRNs support partial deliveries and prevent cumulative quantities exceeding ordered quantities.
- POs and GRNs create operational commitments only; no bill, payment, inventory value or accounting entry is generated.
- Procurement can prepare supplier quotations and POs and record receipts; Admin/Accountant retains approval, issue, cancellation, closure and amendment controls.
- Migrations `20261218_010_procurement_commitments` through `20261218_013_accountant_workspace_access` passed isolated apply/rollback/reapply.
- Authenticated Procurement/Accountant HTTP workflows passed, including self-approval and over-receipt denial.
- Full Phase 1–4 regression, PHP lint and dependency audit passed.

## Next policy gate

## Increment 3 — Customer invoices and tax credit notes

Completed locally on 18 December 2026.

- Advance, Progress and Final invoices originate only from eligible sales orders.
- Active invoice quantities cannot cumulatively exceed ordered quantities.
- Drafts remain unnumbered; issue assigns sequential `INV-00001` numbers.
- Invoice creators cannot issue their own invoices.
- Issued invoices permanently snapshot customer, TRN, order, lines, discounts, VAT, currency, exchange rate and AED values.
- Non-AED invoices require an approved effective-dated AED exchange rate.
- Issued invoices retain verified A4 PDF artifacts.
- Issued corrections use governed full tax credit notes numbered from `CN-00001`; issued credit notes retain PDFs and mark the source invoice Credited.
- Sales receives team-scoped preparation access; Admin/Accountant controls issue and credit notes.
- Authenticated two-Accountant HTTP workflows and direct self-issue denial passed.
- No receipts, allocations, revenue recognition, ledger entries or FTA transmission were added.

## Next policy gate

## Increment 4 — Customer receipts and allocations

Completed locally on 18 December 2026.

- Draft receipts originate from an Issued or Part-paid invoice and remain unnumbered until posting.
- Posting confirms cleared funds, assigns sequential `RCT-00001` numbering and retains a SHA-256-verified PDF acknowledgment.
- Bank Transfer, Cash, Card, Cheque, Online Gateway and Other methods require a payment date and external reference.
- Partial, multi-invoice and multiple-receipt allocation is supported within the same customer and currency.
- Allocation cannot exceed either receipt credit or invoice outstanding balance; the remainder is retained as unapplied customer credit.
- Invoice status recalculates automatically between Issued, Part-paid and Paid.
- Full credit notes release active allocations back to unapplied customer credit while the source invoice remains Credited.
- Posted receipts are immutable and can only be corrected by a reasoned full reversal.
- Admin and Accountant can create, post, allocate and reverse; Sales has team-scoped read-only access.
- Migration `20261218_016_customer_receipts` passed isolated apply, rollback and reapply.
- Domain and authenticated HTTP workflows passed, followed by every earlier Phase 1–4 regression test, 145-file PHP lint and dependency audit.
- No production system, bank reconciliation, revenue recognition, statutory ledger or FTA transmission was changed.

## Next policy gate

## Increment 5 — Vendor bills, supplier credits and payments

Completed locally on 18 December 2026.

- Vendor bills originate from eligible purchase orders and use GRN three-way matching for goods.
- Service, advance, unreceived or above-PO-price billing requires a retained match-exception reason.
- Supplier invoice numbers are unique per supplier and invoice PDFs are retained with size/type controls and SHA-256 verification.
- Positive-rate VAT requires a supplier TRN in the immutable PO snapshot; legitimate non-VAT suppliers remain usable with the correct non-VAT tax code.
- Draft bills use four-eyes posting and receive `BILL-00001` numbering only when posted.
- Input VAT is classified as Pending review, Recoverable or Blocked by Admin/Accountant without creating a VAT-return or ledger posting.
- Supplier-issued partial/full credit notes use four-eyes `VCN-00001` posting and preserve excess value as unapplied supplier credit.
- Supplier payments use Draft/Posted/Reversed control, four-eyes `VPM-00001` numbering, partial/multi-bill allocation and unapplied supplier advances.
- Payment reversal recalculates bill status and preserves immutable allocation/audit history.
- Procurement can prepare and submit bills and see balance summaries; payment references and financial controls remain Admin/Accountant-only.
- Optional future eInvoice UUID, supplier endpoint and structured-document reference fields are captured without claiming ASP transmission.
- Migrations `20261218_017_vendor_bills_payments` and `20261218_018_vendor_einvoice_readiness` passed isolated apply/rollback/reapply.
- Authenticated Procurement/two-Accountant workflows, full Phase 1–4 regression, PHP lint and dependency audit passed.
- Annual revenue is confirmed below AED 50 million; ASP appointment is due by 31 March 2027 and implementation by 1 July 2027.
- Production, bank reconciliation, general ledger, inventory valuation, refunds, VAT filing and FTA/MoF transmission remain unchanged.

## Next policy gate

Define operating-expense, employee-advance, reimbursement, remaining credit-note and profit-recognition policies before the next finance increment.
