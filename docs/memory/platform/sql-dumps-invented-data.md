---
name: sql-dumps-invented-data
description: What a SQL dump in the repository may carry (starters, baseline, fixtures): empty site log, no public IP address, invented people, no card or key; what to empty in a new dump
---

## What may a SQL dump in the repository carry?
- Site log: a dump ships with an empty `log`. A new installation's Site Log starts with the installer's own rows.
- IP addresses: none that is public, written out or as the number `INET_ATON()` makes of it (`forms.ip_address`, `orders.ip_address`, `visitors.ip_address`). A row holds 0 or an address of a documentation range (`192.0.2.0/24`, `198.51.100.0/24`, `203.0.113.0/24`).
- People: invented, and they read as invented. Mail at `example.com`, `.org` or `.net`, a telephone in the 555 exchange (`555-555-5555`), a street that is none (`1234 Any Street`). Our own staff and company addresses count as people too.
- Card numbers, verification numbers, passwords, tokens and keys: empty or a public test value; an encrypted value is not empty.
- Why: the repository and the package are public.

## Which dumps does the rule cover?
- Every `*.sql` in the repository: the shipped ones (`data/backups/<name>_default/`, `includes/install/baseline.sql`), then those under `tests/` and `tools/`. A new dump is read without a change to the test.

## What must be emptied when a dump is made again?
- `log`, `visitors`, `orders`, `order_items`, `order_item_gift_cards`, `ship_tos`, `shipping_tracking_numbers`, `address_book`, `contacts`, `contacts_contact_groups_xref`, `gift_cards`, `user`; `forms.ip_address` is set to 0.
- A sample form stays a filled form: its people get names that read as made up ("Jill Sample"), about as long as the space they stand in.
- Read the sample forms' answers (`form_data`), `comments` and the profile links by eye: the test cannot tell an invented name from a real one.
- A dump has no checksum or manifest of its own; editing it by hand is allowed. An empty table keeps its `LOCK TABLES` block and its line reads `with 0 row(s)`.

## Does a new site keep info@example.com?
- No. The installer writes the site's address over every filled one: `config`, `custom_form_pages`, `page` (comments), `products.email_bcc`, `email_campaign_profiles`. So these stay filled in the starter; an empty one would stay empty.

## Which test keeps it?
- `tests/sql_dump_invented_data_test.php`. Its messages name columns and count rows, never a value.
- The rows of a dump are read with `pg_test_starter_rows($sql, $table)` in `tests/helpers/starter_dump.php`.

Related: docs/memory/platform/starter-site-defaults.md, docs/memory/platform/install-starter-samples-owner.md, docs/memory/platform/install-baseline-build.md
