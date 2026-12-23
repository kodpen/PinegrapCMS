---
name: address-line-widths-step
description: Upgrade step that widens Address 1 and Address 2 of orders, recipients, address book and contacts from 50 to 255; pg_address_line_length() says the limit, 50 until all ten are wide; measured times
module: address_lengths
---

## What does the step do?
- `upgrade_2026_11_0_address_line_widths()` (2026.11.0, #17946): ten columns to `varchar(255)`, one ALTER a table in the order `orders`, `ship_tos`, `address_book`, `contacts`. The decision: `workflow/decisions-made-schema-80.md`.
- Collation, NULL, default and comment are read with `SHOW FULL COLUMNS` and written back, as a MODIFY drops what it does not name. A column already 255 or wider, or a TEXT, is passed, so a second run writes nothing.
- None of the ten is part of an index, so the index's byte limit (767, 3072) does not come up.

## How long does it take?
- Both servers copy the table: 50 utf8mb4 letters are 200 bytes and 255 are 1,020, which needs a second length byte, so the change is not made in place.
- 300,000 rows a table, 4 cores: MariaDB 10.11 `orders` 7.2 s and `contacts` 4.1 s; MySQL 8.0 10.3 s and 5.5 s. A second run is under 0.1 s.
- `address_book` is in `install_heavy_tables()` beside the three that were there; a spent pass pauses before the next table.

## Who says how long an address line may be?
- `pg_address_line_length()` (`includes/fn/address_lengths.php`): 255 where all ten columns are that wide, else 50. No caller writes the number itself.
- Why the narrowest column decides: files land before the upgrade runs, and an address is copied from table to table (book to recipient, billing to contact). One short column cuts it, and the session is not strict, so nobody is told.
- It reads the types through `pg_schema_column_type()`, whose cache an upgrade empties at its end; a request between two passes may still say 50, never 255 too early.

## Which columns stay short?
- `verified_shipping_addresses.address_1` and `address_2` are `varchar(50)`: staff and the Site API write them, no customer's line is copied into them.
- `erp_accounts.address`, `erp_invoices.account_address` and `erp_waybills.ship_to_address` are `varchar(255)` and take Address 1 and Address 2 joined, up to 511 letters. A delivery note opened from an order keeps the whole address in its Notes when it is over 255 (`erp_waybill_order_deliveries()`).

Tests: `tests/address_line_widths_test.php`.

Related: docs/memory/commerce/address-text-lengths.md, docs/memory/release/migration-step-helpers.md
