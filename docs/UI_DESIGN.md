# DubaiTech Workspace UI Design

## Design direction

Use Tabler as the Bootstrap-based visual foundation while retaining DubaiTech branding. The target is a compact business workspace, not a marketing dashboard. Tables, forms, status and next actions should dominate the interface; decorative cards and unused navigation must be avoided.

Tabler is a Bootstrap 5 admin UI kit with responsive layouts, tables, forms, navigation, dark mode and accessibility guidance. Use its official [vertical layout preview](https://tabler.io/admin-template/preview?page=layout-vertical.html) and [UI documentation](https://docs.tabler.io/ui/getting-started) as implementation references. Pin approved assets locally before production deployment.

Phase 2 implements this direction for the existing modules, including responsive and accessibility styles. A brief human cross-device visual check remains part of release packaging because the automated browser host was unavailable.

## Design tokens

| Token | Value | Use |
| --- | --- | --- |
| Primary | `#17679A` | Primary actions, active navigation and links |
| Sidebar | `#102A43` | Vertical navigation background |
| Background | `#F5F7FA` | Main page background |
| Surface | `#FFFFFF` | Tables, forms and panels |
| Text | `#1E293B` | Primary text |
| Muted text | `#64748B` | Metadata and supporting labels |
| Typeface | Inter or system sans-serif | Entire application |
| Body size | 14px | Default content |
| Heading size | 24–28px | Page heading |
| Sidebar width | 240px | Expanded desktop navigation |
| Radius | 6–8px | Forms, menus and panels |
| Page padding | 20–24px | Desktop content area |

Status colours must have text labels and accessible contrast. Colour is never the only status indicator.

## Application shell

- A dark navy, collapsible vertical sidebar with DubaiTech logo.
- A white top bar with global search, quick create and user menu. Notifications will appear only when a real notification workflow exists.
- Breadcrumbs above a compact title/action row.
- A light grey page background and white content surfaces.
- A mobile off-canvas sidebar and touch-friendly primary actions.
- Persistent context such as current customer, document status or selected date range.

## Navigation policy

Display only implemented modules for which the current user has at least one permitted action. Do not link to placeholder pages.

Initial UI work should map existing functions only:

- Dashboard.
- CRM: Customers/Leads and Activities.
- Sales: Quotations.
- Procurement: Vendors, Supplier Quotations and Vendor Payments.
- Administration: Users and Audit Logs for authorised users.

My Workspace, Catalogue, Opportunities, Orders, Operations, Contracts, Finance and Reports appear only as their corresponding phases deliver real workflows and permissions.

## Page patterns

### List pages

- Compact table with sticky header where useful.
- Search and filters in one toolbar.
- One clear primary action.
- Secondary actions in a row dropdown.
- Pagination and record count.
- Saved filters only after a demonstrated need.
- Empty states that explain the next permitted action without sample data.

### Forms

- Group related fields with section headings, not decorative cards.
- Use server-side validation as authoritative and mirror it client-side for convenience.
- Show field-specific errors and preserve submitted values.
- Keep save actions visible on long forms.
- Warn before navigating away from unsaved changes.
- Show concurrency conflicts with a reload/compare path.

### Customer profile

The profile uses permission-filtered tabs: Overview, Company Details, Contacts, Locations, Activities, Opportunities, Quotations, Proposals, Sales Orders, Projects, Tickets, Contracts, Assets, Finance, Documents and Profitability. A tab is present only when its module exists and the user may view it.

### Commercial documents

- Separate editing UI from customer-facing preview.
- Show document number, version, status and approval state consistently.
- Keep internal costs and profit in permission-protected panels.
- Accepted documents expose revision/amendment actions, not ordinary edit actions.
- PDF output uses a dedicated template rather than screen CSS alone.

## Responsive behaviour

- At desktop widths, retain the 240px sidebar and dense tables.
- At tablet widths, collapse the sidebar and allow filter toolbars to wrap.
- At phone widths, use prioritised columns, stacked metadata and overflow action menus.
- Do not force a desktop-wide quotation editor into an unreadable viewport; use line-item cards or controlled horizontal scrolling.

## Accessibility acceptance criteria

- All functions are reachable by keyboard.
- Focus is visible and follows a logical order.
- Every form control has a persistent label and associated error.
- Icons have accessible names or are hidden from assistive technology when decorative.
- Dialogs trap focus and restore it on close.
- Status never depends on colour alone.
- Touch targets are appropriately sized.
- Reduced-motion preferences are respected.
- Tables expose headers and meaningful captions or surrounding headings.

## UI migration sequence

1. Introduce pinned Tabler/Bootstrap assets and shared shell components.
2. Convert login and the application shell.
3. Convert lists, tables, badges, pagination and alerts.
4. Convert customer, quotation, vendor and call forms without changing business behaviour.
5. Remove production-facing version text, sample buttons, update links and development notes.
6. Validate desktop, tablet, mobile, keyboard and print/PDF layouts.
