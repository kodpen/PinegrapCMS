---
name: orders-export-portions
description: Orders › Export reads and writes the orders in portions of 500, for the single file, the Excel file and the multiple files: why, and what must stay the same in the file
---

## Why does Orders › Export read the orders in portions?
- It read every order, recipient and line, and the answers of every form of the site, into memory before the first row: with `memory_limit` 128M the export of about 9,000 orders ended in an empty page with status 500 (#19367).
- Now `includes/fn/order_export.php` reads the ids of the filtered orders first, then 500 orders at a time with their recipients, lines, tracking numbers and form answers, and writes their rows before it reads the next 500.

## What stays the same in the file?
- The bytes: columns, their order, encoding and the order of the rows. The custom billing and shipping columns stand in the headings, so their names are read for all orders before the first row.

Related: docs/memory/platform/export-file-whole.md, docs/memory/commerce/order-export-filter-joins.md, docs/memory/platform/list-excel-export-limits.md
