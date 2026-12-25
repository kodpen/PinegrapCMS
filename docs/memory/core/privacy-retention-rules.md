---
name: privacy-retention-rules
description: Privacy centre retention rules (P6-P9): bounds, settings, dry run and yes, the nightly pass through the erase entries, skips and activity, privacy_rule audit lines
module: privacy_retention
---

## Which rules are there?
- `pg_privacy_rules_catalogue()` (`includes/fn/privacy_retention.php`): `contacts` (passive, 3 years, 1-20), `forms` (2 years, 1-20; per form by page id, 0 keeps that form), `carts` (incomplete orders, 90 days, at least 31), `orders` (years the shop types, 1-30; empty is never), `requests` (closed requests, 3 years from `closed_at`, 1-20, own entry, no person skip; `privacy-requests.md`). Also `volunteers`. All off by default.
- The pass interval: 1 to 183 days, default 1 (`pg_privacy_rules_interval_limits()`).
- `chats`: `privacy-rule-site-chats.md`; `amazon_orders`: `commerce/amazon-privacy-rule.md`.

## Where are they kept?
- `config_text` `privacy_rules` (rules, periods, `approved_at`/`approved_by`, interval) and `privacy_rules_state` (per rule `last_run_at`, a pass under way: `started_at`, `cursor`, counts). Read without `pg_config_text()`'s cache.

## Who may change them?
- `pg_privacy_rules_may_change()`: role <= 2, who saves Site Settings (`pg_settings_reader()`); Privacy centre readers see them. `pg_privacy_rules_save()` and `pg_privacy_rule_approve()` refuse others.
- A rule switched on, off, or given another period (forms: per-form periods too) loses its yes (`pg_privacy_rules_from_input()`): next run is a dry run.

## How does a rule run?
- First `pg_privacy_rule_dry_run()`: total, the first 200 checked (counts, skips), five sample ids. A yes (`pg_privacy_rule_approve()`) lets the nightly pass run it.
- `job.php`: `pg_privacy_rules_due()` (midnight to six, site time; a rule on, approved, past its interval or under way), `pg_privacy_rules_run(5)`: 25 ids a query from the last done, a row at a time; state saved after each rule.
- Each row goes through `pg_privacy_erase_run($scope, $apply, pg_privacy_rule_entries($key))`, the erasure's own entries and actions: contacts as the whole person (`pg_privacy_erase_scope()`); forms the submission with files, revisions, comment thread, bell rows, application entry and its reviews; carts the `ship_tos` and `orders` entries (row kept, the orders entry's own field set, `pg_privacy_rule_cart_fields()`); orders `ship_tos`, `order_returns`, `shipment_labels`, `orders`.
- One others answered on a public page stays: `erased-member-topic-stays.md`.
- No rule reaches `pg_privacy_rules_never_entries()`: ERP accounts, invoices, quotes, waybills, receipts, cheques, `order_documents`.
- Carts and orders are picked only while still personal (`pg_privacy_rule_pending_where()`): an anonymised row is not taken again.

## Who is skipped (P8)?
- In order: staff (role < 3, a `user_manage_*` = yes or a `manage_*` right; unknown role too), an open order (complete or exported within 60 days, or refund pending, failed or manual), an open return (`pg_return_open_statuses()`).
- Then a gift card or store credit balance, a booking ahead (`pg_booking_erase_cancel_where()`), and for passive contacts any activity since the cutoff: sign-in `user_online_timestamp`, contact change, consent answer, a volunteer profile, and the rows of `pg_privacy_rule_activity_checks()` (order, form, booking, chat, message, survey answer, queue number, journey; `privacy-engine-hunt.md`).

## The audit trail (P9)?
- One `pg_audit('run', 'privacy_rule', 0, [], …, <rule>)` a finished pass: rule, period, unit, checked, changed, skipped, deleted, anonymised. Saves are `update`, the yes `approve`, same type.
- `pg_privacy_retention_run()` deletes with `pg_audit_retention_delete_query()`: `privacy_rule` lines and erasures (`erase` on `person`) stay at least 3 years (`record_years`) whatever `audit_log_retention_years` says (shown on the Audit Trail card).

## Tests?
- `tests/privacy_retention_test.php` (bounds, input, role, skips, entries, candidates, due, audit, keep); `privacy_new_tables_test.php` (activity).

Related: [[privacy-log-retention]], [[personal-data-erasure]], [[privacy-inventory]]
