# DubaiTech Workspace Architecture

## Architectural decision

Use a modular monolith and migrate one workflow at a time. Existing PHP entry points remain operational while business logic moves behind module services, repositories, policies and templates. This preserves document numbers, records and working behaviour while creating clear boundaries for future CRM, sales, procurement, operations and finance capabilities.

## Current request flow

```text
Browser request
  -> PHP route file
  -> lib.php bootstrap
  -> configuration, session, security headers and authentication
  -> route-level validation and business logic
  -> PDO queries
  -> inline PHP presentation template
```

The current flow is functional but route files often combine validation, transactions, queries and HTML. Extraction will be incremental; routes will become thin controllers rather than being replaced all at once.

## Target request flow

```text
Public entry point or route
  -> Core bootstrap
  -> Authentication middleware
  -> Permission policy and visibility scope
  -> Module controller
  -> Application service
  -> Repository / transaction boundary
  -> Relational data and immutable snapshots
  -> Presenter / template
  -> Audited response
```

Every export, PDF, search, attachment and background job must use the same policies as interactive pages.

## Target module boundaries

| Module | Owns | Does not own |
| --- | --- | --- |
| Core | Configuration, database, migrations, logging, clock, transactions, shared validation | Business permissions or document semantics |
| Authentication | Accounts, sessions, MFA, password lifecycle | Commercial authorisation |
| Administration | Roles, permissions, settings, numbering and templates | Operational transactions |
| CRM | Organisations, contacts, locations, account ownership and activities | Revenue recognition |
| Sales | Opportunities, quotations, proposals and sales orders | Supplier commitments |
| Procurement | Vendors, supplier quotations, purchase orders and deliveries | Customer receipts |
| Catalogue | Products, services, categories and price lists | Historical document mutation |
| Operations | Tickets, site visits, projects, assignments, assets and timesheets | Unprotected labour rates |
| Contracts | AMC contracts, subscriptions, entitlements and renewals | Ad-hoc support activity |
| Finance | Invoices, receipts, bills, payments, allocations, expenses, tax and recognition | Quotation pipeline value as revenue |
| Reports | Permission-filtered read models and exports | Independent writes to source records |

Modules may call explicit application services from another module. They must not query another module's private tables from templates.

## Proposed directory evolution

```text
app/
  Core/
  Authentication/
  Administration/
  CRM/
  Sales/
  Procurement/
  Catalogue/
  Operations/
  Contracts/
  Finance/
  Reports/
config/
database/
  migrations/
public/
  assets/
templates/
tests/
bin/
```

Phase 1 introduced `app/Core`, `database/migrations`, `bin` and `tests`. Moving existing public routes into a dedicated `public` directory is deferred until Hostinger document-root support is confirmed. Until then, Apache denies internal directories and sensitive extensions.

## Core services introduced in Phase 1

- `Database` creates consistent PDO connections.
- `MigrationRunner` records migration ID, checksum, batch and application time; it rejects modified applied migrations.
- `Reconciler` validates JSON, totals, revisions, links, document references and supplier payments.
- `config.php` loads environment values or an external private configuration file.

## Configuration strategy

- Production secrets come from server environment variables or `DT_CONFIG_FILE` outside the public directory.
- Repository configuration contains validation and safe non-secret defaults only.
- Development, testing, staging and production use distinct databases, session names, logs and credentials.
- `DT_FORCE_HTTPS` and `DT_ALLOW_WEB_INSTALL` are explicit deployment settings.
- `DT_APP_KEY` is a unique 32-byte hexadecimal key used only to encrypt MFA secrets at rest; it must be backed up securely and must differ by environment.
- `.env.example` is documentation only; no dotenv dependency is currently introduced.

## Dependency strategy

Composer is used for the maintained `robthree/twofactorauth` TOTP implementation and its local BaconQrCode provider. Exact versions are recorded in `composer.lock`, dependency audits are part of release testing, and `vendor/` is denied from direct access under both Apache and the PHP development router. Tabler assets are pinned and deployed locally rather than relying on a production CDN.

## Document and financial invariants

- Existing document numbers are never regenerated.
- Accepted documents become immutable when that feature is introduced.
- Corrections create revisions, amendments, credit notes or reversals rather than overwriting history.
- Customer-facing snapshots exclude internal costs, supplier information, profit and private notes.
- Quoted value, confirmed orders, recognised revenue, invoicing and cash receipts remain distinct.
- Supplier quotes, purchase commitments, vendor bills and vendor payments remain distinct.
- Unknown costs remain null.
- Exact decimal value objects replace floating-point arithmetic before finance functionality expands.

## Deployment topology

The intended initial topology remains a single PHP web application, one MySQL database and scheduled jobs provided by the host. A separate queue, cache or service should be added only when an evidenced workload requires it. Production deployment requires a staging copy, private configuration, HTTPS, a least-privilege database user, private backups and a controlled release package containing only approved public/application files.

## Architectural risks and controls

- **Mixed legacy and modular code:** preserve behaviour with characterization and HTTP workflow tests before each extraction.
- **DDL auto-commit in MySQL:** make migrations idempotent, back up first and provide explicit down actions.
- **JSON-to-relational drift:** dual-read verification precedes any switch; original snapshots remain available.
- **Permission leakage:** central policies must constrain queries, not only navigation.
- **Hosting limitations:** verify capabilities before restructuring the document root or adding background processing.
