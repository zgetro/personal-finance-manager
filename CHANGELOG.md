# Changelog

## [Unreleased]

### Added

- **Offline module licensing and activation.** Paid modules now ship locked and are unlocked with a signed `PFL1` activation key issued by the external business portal; verification is fully offline using an Ed25519 public key, so the self-hosted app never needs to call home or own payment state. Keys bind to the household and a singleton installation ID, declare per-module perpetual or fixed terms, and are re-verified on every license read so the database is never treated as authority. The app stores only entitlements, exposes `Settings → License` to activate, replace, or deactivate a key, and gates module enablement in `PluginManager::setEnabled()`. A non-production `license:issue` helper can mint keys for local testing; the private key never ships. Affects `app/Licensing/`, `app/Models/{Installation,HouseholdLicense,LicenseEntitlement}.php`, `app/Enums/LicenseTerm.php`, `app/Plugins/`, `app/Http/Controllers/Settings/LicenseController.php`, `app/Console/Commands/IssueLicense.php`, `config/licensing.php`, the three licensing migrations, and `resources/js/pages/settings/license.tsx`.
- **Multi-Currency Support plugin.** Household members can earn and keep accounts in their own currencies while balances, budgets, goals, investments, and reports stay accurate in the household base currency. It ships as a built-in, opt-in plugin that is disabled by default; switching it off restricts currency choices to the household base currency and stops cross-currency conversions. Affects `app/Plugins/`, `app/Services/CurrencyExchange.php`, the account, investment, goal, budget, and household controllers, and the Plugins settings page.
- **Third-party dependency tracking and API usage log.** The plugin declares its exchange-rate provider as a third-party dependency, showing free/paid status, API-key requirements, registration and documentation links, and a live dependency status. Provider API keys are stored encrypted with a masked hint, and every request is logged with the endpoint (query string stripped), HTTP status, latency, and a one-way key fingerprint. The default provider is frankfurter.dev (ECB reference rates, free, no key required). Affects `plugin_dependencies`, `api_usage_logs`, `app/Services/ApiUsageLogger.php`, `app/Plugins/PluginManager.php`, and `resources/js/pages/settings/plugins.tsx`.
- **Passkey enrollment after registration.** New users are redirected to `/register/passkey` after signing up and can add a passkey immediately, with a "Skip for now" link to the dashboard. The registration response marks the just-entered password as confirmed so the passkey management endpoints are usable without a second confirmation prompt. Affects `app/Http/Responses/RegisterResponse.php`, `app/Providers/FortifyServiceProvider.php`, `routes/web.php`, and `resources/js/pages/auth/passkey-setup.tsx`.
- **Household invitation emails.** Creating a household invitation now sends a mail notification containing the invite link, in addition to showing the link in household settings. Affects `app/Notifications/HouseholdInvitationNotification.php` and `app/Http/Controllers/Settings/HouseholdController.php`.

### Changed

- **Plugins declare their own license policy.** `Plugin::licensePolicy()` lets each module declare whether a license is required and whether it is perpetual or fixed-term, and the app enforces that declared term so the portal cannot sell a lifetime module as fixed-term (or the reverse). `CurrencyExchangePlugin` remains free so V1 behaviour is unchanged.
- **Currency choices follow the plugin and its provider.** Invitations, household members, accounts, budgets, goals, and investments validate currencies against the plugin's provider-supported list, and reports convert foreign activity into the household base currency. `currency:refresh` only calls the provider while the plugin is enabled, and switching providers removes quotes left behind by the previous provider so stale rates cannot be reused.
- **Invitation links now ask the invitee to set a password.** Opening an invitation link as a guest renders a set-password page instead of redirecting to login. Submitting it creates a verified account for the invited email, joins the household, logs the user in, and continues to passkey enrollment. Affects `app/Http/Controllers/InvitationController.php`, `routes/web.php`, and `resources/js/pages/auth/accept-invitation.tsx`.
- Existing accounts invited to a household are sent to login with the invitation as the intended destination; the invitation is accepted after they authenticate.

### Fixed

- Re-enabling the Multi-Currency plugin now resets its dependency status before the next health check, so the dependency card cannot stay stuck on "Plugin disabled" after the plugin is turned back on. Covered by `tests/Feature/PluginTest.php`.
- Passkey registration now works behind Herd's HTTPS site by accepting both the configured `APP_URL` scheme and its opposite scheme as allowed WebAuthn origins. Affects `config/fortify.php`.
- Fixed passkey enrollment not being offered after a successful registration.

### Security

- **License tamper and replay protection.** A stored key that no longer verifies is marked `invalid` and audited as `license.tampered`; an older key cannot replace a newer activation, and a key issued for another household or installation is rejected. Clock rollback beyond a one-day tolerance is refused using a persisted `installations.last_seen_at`, and fixed-term modules expire without deleting household data.
- Provider API keys are encrypted at rest and never rendered in full. API usage logs record only a SHA-256 fingerprint and strip query strings, so keys and request parameters are not persisted in the log.
- Invitation links can only create accounts for emails that do not already exist. An existing account's password is never changed through an invitation token; the user must authenticate, and the invitation email must match the authenticated account.
- Invitation tokens remain single-use, expiring after seven days, and are rejected after acceptance, revocation, or expiry.

### Verification

- Branch `v2-goals-module-commerce`, uncommitted changes on top of `9baf676`.
- `php artisan test --compact`: **98 passed, 528 assertions**.
- `npx tsc --noEmit`: pass.
- `npm run build`: pass.
- `vendor/bin/pint --dirty --format agent`: pass.
- `vendor/bin/phpstan analyse` on the licensing, plugin, model, controller, and command paths: pass. Whole-app PHPStan still reports pre-existing errors outside this change.
- Added `tests/Feature/LicenseActivationTest.php` covering activation, signature/household/installation binding, term policy enforcement, expiry, replay, clock rollback, tamper detection, enablement gating, and deactivation. Licensed test modules live in `tests/Fixtures/`.
- Manually activated and deactivated a key in the local Herd preview to verify the `Settings → License` page.
- `npx tsc --noEmit`: pass.
- `npm run build`: pass.
- `vendor/bin/pint --dirty --format agent`: pass.
- Added `tests/Feature/InvitationTest.php` covering the set-password page, account creation and household join, existing-account handling, matching/mismatched authenticated users, expired invitations, and invitation email delivery.
- Updated `tests/Feature/Auth/RegistrationTest.php` to cover the post-registration passkey redirect and setup page.
- Added `tests/Feature/CurrencyExchangeTest.php` and `tests/Feature/PluginTest.php` covering plugin gating, provider refreshes, stored-rate conversion, foreign-currency budgets and reports, dependency metadata, encrypted key storage, usage logs, status checks, and permission boundaries.
- Live provider check against `api.frankfurter.dev` returned six usable rates and stored them with the current provider label.

## [1.0.0] - 2026-12-04

Tagged `v1.0.0` at commit `d9afe7b` on branch `main`. The entries below were implemented and verified locally before the tag was created.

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
