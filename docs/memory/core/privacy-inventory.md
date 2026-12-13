---
name: privacy-inventory
description: Personal data inventory (privacy_inventory.php): the catalogue beside the erase table list, live counts, transfers from the registry rows' country and data, the tests
module: privacy_inventory
---

## What is it?
- `pg_privacy_inventory()`: one line per table holding personal data: `categories`, `subjects` (customer, visitor, applicant, staff), `purpose` (English), suggested `ground`, `retention` (a key or a list), optional `person` (column, `int`|`text`) and `where`. Keys and English labels: `pg_privacy_inventory_categories()`, `_subjects()`, `_grounds()`, `_retentions()`. Pure; loaded by `functions.php`.
- Grounds and retentions are suggested defaults, not legal advice; the Privacy centre's screen (KV2) says so once.

## How is it kept live?
- `tests/privacy_inventory_test.php` fails when `pg_privacy_erase_tables()` reaches a table the catalogue lacks, when a line is not whole, and when a `person` column is not one the erasure finds or replaces in that table (so it exists wherever the erasure runs).
- A new personal table goes into both lists in the same PR.
- Tables no erasure reaches are listed too when they hold an IP address: `visitors` (retention `visitor_records` and `visitor_ips`), `waf_log` (`firewall_log`), `api_request_log` (`api_log`); IP and cookie, visitors, legitimate interest, no `person` column, so counted but never erased by a person's erasure (#10998, `test_privacy_inventory_names_the_logs_holding_ip_addresses`).
- A retention key names the setting that sets it (`pg_privacy_inventory_retentions()`); every period also shows in Site Settings › Visitors and privacy › How long we keep data (`ui/settings-privacy-retention.md`).
- A table a rule reaches names its key (`pg_privacy_inventory_rule_retentions()`), and only such a table; `test_privacy_inventory_retention_follows_the_rules`. Exceptions: `files` covers form files only, `customer_rhythm` follows the orders rule through its nightly rebuild.
- Own periods: `ad_conversion_events` `ad_conversions` (PG_AD_CONVERSION_KEEP_DAYS, 30), `consent_log` `consent_history` (3 years, answer in force always), `order_documents` `until_erased` (no rule reaches it).

## How are the counts read?
- `pg_privacy_inventory_counts()`: `COUNT(*) AS records` and, with a person column, `COUNT(DISTINCT NULLIF(col, 0 or ''))` as people; an `int` column counts only rows linked to somebody (`col > 0`). `files` counts only files of form submissions (`where`).
- A missing table or column (`pg_schema_has()`) or a failed query (`db_q()` answers false) gives `null`: not known, never 0.

## What are the transfers?
- Every registry row carries `country` (two letters, or `*` for a network with no one country) and `data` (category keys, or `array('none')`) from `pg_connections_transfer_fields()` in `includes/fn/connections_registry.php`; `pg_connections_row_problems()` names a row without them (`api/connections-registry.md`).
- `country` is the contracting company's seat as known when written; the shop checks it for its own notice.
- `pg_privacy_transfers($registry, $states, $site_country)`: rows connected, needing attention, or with no state (may be in use); `personal` unless data is `none`; `abroad` when personal and the country is not the site's (`*` is abroad). `pg_privacy_transfers_live()` reads the states as the Connections screen does (`pg_connections_screen_facts()`), calling no service.
- `pg_privacy_transfers_live()` adds the problem report while on, `listed`: shown with "No personal data" (`platform/problem-report-question.md`).

## Who checks that its labels are translated?
- Privacy centre passes each purpose, category, subject, ground and retention through `lang()` from the catalogue's strings, which `check_lang.php` cannot see. `test_privacy_inventory_labels_translated` (`tests/privacy_inventory_test.php`) fails on any of them with no Turkish key: a new catalogue line adds its purpose with `tr_add.php`. Four purposes stayed English on the Turkish screen until #13080.

Related: [[personal-data-erasure]], [[privacy-log-retention]]
