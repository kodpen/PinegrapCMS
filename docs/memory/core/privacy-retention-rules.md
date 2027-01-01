---
name: privacy-retention-rules
description: Privacy centre retention rules (P6-P9): bounds, settings, dry run and yes, the nightly pass, skips and activity, privacy_rule audit lines
module: privacy_retention
---

## Which rules are there?
- `pg_privacy_rules_catalogue()` (`includes/fn/privacy_retention.php`): `contacts` (passive, 3 years, 1-20), `forms` (2 years, 1-20; per form by page id, 0 keeps that form), `carts` (incomplete orders, 90 days, at least 31), `orders` (years the shop types, 1-30; empty is never), `requests` (closed requests, 3 years from `closed_at`, 1-20; `privacy-requests.md`), `volunteers`. Off by default.
- The pass interval: 1 to 183 days, default 1 (`pg_privacy_rules_interval_limits()`).
- `chats`: `privacy-rule-site-chats.md`; `conversations`: `privacy-rule-customer-conversations.md`; `amazon_orders`: `commerce/amazon-privacy-rule.md`.

## Where are they kept?
- `config_text` `privacy_rules` (rules, periods, `approved_at`/`approved_by`, interval) and `privacy_rules_state` (per rule `last_run_at`, a pass under way: `started_at`, `cursor`, counts). Read uncached.

## Who may change them?
- `pg_privacy_rules_may_change()`: role <= 2, who saves Site Settings (`pg_settings_reader()`); Privacy centre readers see them. `pg_privacy_rules_save()` and `pg_privacy_rule_approve()` refuse others.
- A rule switched on, off, or given another period (forms: per-form periods too; conversations: another tick) loses its yes (`pg_privacy_rules_from_input()`): next run is a dry run.

## How does a rule run?
- First `pg_privacy_rule_dry_run()`: total, the first 200 checked (counts, skips), five sample ids. A yes (`pg_privacy_rule_approve()`) lets the nightly pass run it.
- `job.php`: `pg_privacy_rules_due()` (midnight to six; a rule on, approved, past its interval or under way), `pg_privacy_rules_run(5)`: 25 ids a query from the last done, a row at a time, the time shared by the rules due; state saved per rule.
- Each row goes through `pg_privacy_erase_run($scope, $apply, pg_privacy_rule_entries($key))`, the erasure's own entries and actions: contacts as the whole person (`pg_privacy_erase_scope()`); forms the submission with files, revisions, comment thread, bell rows, application entry and its reviews; carts the `ship_tos` and `orders` entries (row kept, the orders entry's own field set, `pg_privacy_rule_cart_fields()`); orders `ship_tos`, `order_returns`, `shipment_labels`, `orders`.
- One others answered on a public page stays: `erased-member-topic-stays.md`.
- None reaches `pg_privacy_rules_never_entries()`: ERP accounts, invoices, quotes, waybills, receipts, cheques, `order_documents`.
- Carts and orders are picked while still personal (`pg_privacy_rule_pending_where()`), not twice.

## Who is skipped (P8)?
- Staff (role < 3, any `user_manage_*` or `manage_*` right; unknown role too), an open order (complete or exported within 60 days, or refund pending, failed or manual), an order without an invoice (contacts), an open return (`pg_return_open_statuses()`).
- What still runs, by order, person and form: [[privacy-still-running]].
- Then a gift card or store credit balance that can still be spent, a booking ahead, [[privacy-running-subscription]], and for contacts any activity since the cutoff: sign-in `user_online_timestamp`, contact change, consent answer, a volunteer profile, and the rows of `pg_privacy_rule_activity_checks()` (order, form, booking, chat, message, survey answer, queue number, journey, visit, invoice, quote; `home-care-firm-hunt.md`).

## The audit trail (P9)?
- One `pg_audit('run', 'privacy_rule', …)` a finished pass: rule, period, unit, checked, changed, skipped, deleted, anonymised, failed. A part that failed: `privacy-erasure-can-be-finished.md`. Saves are `update`, the yes `approve`.
- `pg_privacy_retention_run()` deletes with `pg_audit_retention_delete_query()`: `privacy_rule` lines and erasures (`erase` on `person`) stay at least 3 years (`record_years`) whatever `audit_log_retention_years` says.

## Tests?
- `tests/privacy_retention_test.php`.

Related: [[privacy-log-retention]], [[personal-data-erasure]], [[privacy-inventory]]
