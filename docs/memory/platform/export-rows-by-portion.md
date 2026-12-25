---
name: export-rows-by-portion
description: Contacts, Products, Gift Cards, Key Codes and ERP exports read their rows a portion at a time, in the order of the file; the reader they share, the measured sizes, why an order ends in the id
module: export_rows
---

## How does a large export stay inside the memory limit?
- The ids of the filtered rows are read first, in the order of the file; the rows are then read by id, one portion at a time, and written before the next portion is read. The file is the same byte for byte as one written from a single read (#19641, PR #19790).
- `pg_export_ids($sql, $params)` and `pg_export_rows($ids, $read, $at_once)` (`includes/fn/export_rows.php`) are the one reader: Contacts, Gift Cards and Key Codes 500 rows at a time, Products 200. A new list export uses them, with `export_hold.php` around it (`export-file-whole.md`).
- Contacts, Gift Cards and Key Codes read inside `START TRANSACTION WITH CONSISTENT SNAPSHOT`, so an edit made meanwhile does not mix two states; Products and ERP do not. A row without its portion's answer is left out by the reader.
- The Orders export keeps its own portions, which are bounded by order lines too (`commerce/orders-export-portions.md`).

## Why does the order end in the id?
- Rows with the same name or the same last change have no order of their own, so the database may give them differently each time. Gift Cards and Key Codes now end in the id; their file holds the same lines as before, only such equal rows can stand in another order.

## What is read beside the rows?
- Products: submit form fields, stock by location and market prices are read once a portion, for its products only (`pg_stock_rows_by_product($ids)`, `pg_market_prices_by_product($ids)`). The names of the submit form fields are read first, as they are columns.
- ERP: `erp_export_part_rows()` reads accounts, receipts and invoices 500 at a time or fewer; a record that is gone when its part is read fails the file, as the Export History would list it (`erp_export_in_order()`).

## How large can the lists be? (memory limit 128 MB, 30 seconds)
- Peak before and after, each on a fresh PHP process: 50,000 contacts 82 → 16 MB (Excel), 50,000 gift cards 80 → 14, 50,000 key codes 62 → 14, 20,000 products in 3 markets and 3 stock locations 68 → 16, 20,000 ERP accounts 90 → 14, 20,000 receipts 62 → 12. 20,000 ERP invoices were read by part already: 34. Each takes 1.5 to 7 seconds.

Tests: `tests/export_rows_test.php` (old and new writer compared byte for byte).

Related: docs/memory/platform/export-file-whole.md, docs/memory/commerce/orders-export-portions.md
