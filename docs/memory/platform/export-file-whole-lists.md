---
name: export-file-whole-lists
description: Gift Cards, Key Codes, Campaign Profiles, order rhythm (Customers Report) and ShipWorks: a read that fails gives no file (ShipWorks: its XML error) and marks no order
module: customer_rhythm_report
---

## What do these exports do when their rows cannot be read?
- Gift Cards, Key Codes, Campaign Profiles and the order rhythm of the Customers Report send no file, as CSV or with Export to Excel: the person gets the error page of `export-file-whole.md`, status 500.
- Before (#18769) the headings went out first: the error page was printed into the CSV with status 200, and Export to Excel made a workbook of it.

## Why did the order rhythm end early without a word?
- `pg_customer_rhythm_csv_print()` reads in slices with `db_q()`, which answers `false` and does not throw. A slice that cannot be read now ends in `pg_db_failed()`, which the hold turns into the error page.

## What does ShipWorks get when its orders cannot be read?
- An `<Error>` in its own XML with status 200, as every other error of `shipworks.php`, never an HTML page. No order is marked as exported: that comes after the last order was read.

Related: docs/memory/platform/export-file-whole.md, docs/memory/commerce/shipworks-order-feed.md
