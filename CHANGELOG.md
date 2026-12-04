# Changelog

## [Unreleased]

_Recorded from the working tree on branch `main` (base commit `7d17993`). These changes are implemented and verified locally but are not committed or released yet._

### Added

- **Household-first finance model.** Added households, membership roles (owner/admin/member/viewer), invitations, and per-member finance visibility. Adults keep private finances by default; the `can_view_all_finances` flag grants household-wide visibility explicitly. Prevents one adult's accounts and transactions from leaking into another's views. Affects `app/Models/Household*`, `app/Services/HouseholdProvisioner.php`, `app/Http/Middleware/EnsureHousehold.php`, and the account/transaction policies. Covered by `tests/Feature/HouseholdIsolationTest.php`.
- **Accounts, transactions, and ledger.** Added bank, cash, credit card, loan, and investment accounts; income/expense/transfer/refund/fee/interest/investment/loan-payment transaction types; transaction splits; and ledger-derived balances. Money is stored as integer minor units with original currency and base-conversion fields, never floats. Affects `app/Models/Account.php`, `app/Models/Transaction.php`, `app/Models/TransactionSplit.php`, `app/Support/Money.php`, and `app/Http/Controllers/AccountController.php`, `TransactionController.php`.
- **Statement imports with review queue.** Added CSV upload staging into `import_batches` and `raw_import_rows`, header and amount normalization, duplicate detection via row fingerprints, a review step, and commit into the ledger. Raw files and rows are preserved for audit. Affects `app/Services/StatementParser.php`, `app/Http/Controllers/ImportController.php`, and the import migrations. Covered by `tests/Feature/StatementImportTest.php`.
- **Categorisation rules and review workflow.** Added household categories, keyword-based categorisation rules, suggested categories, and transaction statuses (`imported`, `needs_review`, `suggested`, `verified`, `rejected`, `reconciled`). Suggestions are never posted automatically; users verify them.
- **Budgets, goals, and investments.** Added monthly budgets with progress, savings goals with contributions, and investment assets with valuation history. Affects `app/Models/Budget.php`, `Goal.php`, `GoalContribution.php`, `InvestmentAsset.php`, `InvestmentValuation.php`, and their controllers.
- **Accurate finance reporting.** Added dashboard and report summaries where transfers, investments, and loan principal never inflate ordinary income or expenses. Net worth combines liquid accounts, liabilities, and investment valuations. Affects `app/Services/FinanceReports.php`, `app/Http/Controllers/DashboardController.php`, and `ReportController.php`.
- **React/Inertia UI.** Added the dashboard, setup wizard, accounts (list/detail), transactions (list/detail with edit form), imports, categories, budgets, goals, investments, reports, household settings, privacy settings, and API-token settings pages, plus shared finance components (`stat-card`, `progress-bar`, `empty-state`, `status-badge`, `pagination`, `form-controls`) and money formatting helpers. Uses Wayfinder-generated route helpers throughout.
- **Local API.** Added `/api/v1/accounts`, `/api/v1/transactions`, and `/api/v1/reports/summary` with personal bearer tokens, SHA-256 hashed at rest, read/write abilities, and tokens shown only once. Affects `app/Models/ApiToken.php`, `app/Http/Middleware/AuthenticateApiToken.php`, and `app/Http/Controllers/Api/`.
- **Privacy settings v1.1.** Added a consent manager and privacy settings page covering operational telemetry, product analytics, service-interest signals, personalized recommendations, and lead/contact sharing. Outbound telemetry is disabled at the platform level (kill switch) and banking credentials are never stored. Affects `app/Models/Consent.php`, `app/Http/Controllers/Settings/PrivacyController.php`, and `resources/js/pages/settings/privacy.tsx`.
- **Demo data and setup.** Added the first-run household wizard and `DemoDataSeeder` with a demo household, accounts, transactions, categories, budgets, goals, investments, import history, rules, and consents.

### Changed

- The dashboard route now requires a household; users without one are redirected to the setup wizard. `tests/Feature/DashboardTest.php` was updated to provision a household before asserting the dashboard loads.
- Sidebar and settings navigation now include Dashboard, Accounts, Transactions, Imports, Categories, Budgets, Goals, Investments, Reports, Household, Privacy, and API tokens.

### Fixed

- Authorizing account and transaction actions no longer fails at runtime; the base controller now uses Laravel's `AuthorizesRequests` trait.
- Dashboard and report summaries now accept the `CarbonImmutable` dates returned by the application's date configuration, matching `FinanceReports` method signatures.

### Security

- Cross-household access to accounts, transactions, imports, and reports is denied server-side.
- Household members without `can_view_all_finances` cannot view another adult's accounts or transactions.
- API tokens are stored hashed, scoped to read/write abilities, and revealed only once at creation.
- No banking credentials are stored, and all outbound telemetry is disabled by default while the core finance features work without cloud AI.

### Verification

- `php artisan test --compact`: **49 passed, 168 assertions**.
- `npx tsc --noEmit`: pass.
- `npm run build`: pass.
- `vendor/bin/pint --dirty --format agent`: pass.
- Manual preview check: dashboard, accounts (list/detail), transactions (list/detail), imports, categories, budgets, goals, investments, reports, and all settings pages render with no browser console errors.

### Known limitations

- Statement import currently supports CSV only. XLSX and PDF statement formats are not implemented and would require dependency approval.
- Currency conversion uses a 1:1 placeholder until exchange-rate handling is added.
- The central marketplace/telemetry ingestion service and mobile app are out of scope for this release.
