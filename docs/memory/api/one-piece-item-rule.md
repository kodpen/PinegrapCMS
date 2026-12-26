---
name: one-piece-item-rule
description: One rule for QuickBooks and Xero on a product's second item, the one of its lines sent as one: its two names, which line is on it, the sold line of a return; why Paraşüt keeps its own
module: accounting_one_piece
---

## Where is the rule both drivers follow?
- `includes/fn/accounting_one_piece.php`, loaded by the two drivers alone (`accounting_sync_quickbooks.php`, `accounting_sync_xero.php`), so a site that books into neither never reads it.
- The pairing's local_table: `PG_ACCOUNTING_ONE_PIECE` (`products_one_piece`).
- The names, first and second: `pg_accounting_one_piece_names($name, $product_id, $limit)`; the limit is 100 at QuickBooks and 30 at Xero. What stands before the product's id is the driver's: each service refuses other signs in a name.
- Whether a line is on the second item: `pg_accounting_one_piece_line($line, $split)`. The service's own split says whether a line goes as one; a line given back follows the split of the line it was sold on (`sale_line`).
- The sold lines of an ERP return: `pg_accounting_one_piece_sold($lines)`, by `parent_line_id`. A gift card refund's: `pg_accounting_one_piece_first($lines, $product_id)`.

## What stays in each driver?
- The split itself (Xero takes a discount on an invoice and four decimals, QuickBooks neither), looking for, making and pairing an item, and what Xero does when an item changed there.

## Does Paraşüt share it?
- No. Its second card has a code of its own (`PG-<id>-SUM`), one and no second, is kept in `config_text`, and the invoice's `one_piece` mark decides, not a split (`erp/erp-parasut-one-piece-card.md`). A sold line is not looked up there.

Tests: `tests/accounting_one_piece_test.php`; the documents of each service in `tests/quickbooks_one_piece_item_test.php` and `tests/xero_one_piece_item_test.php`.

Related: docs/memory/api/quickbooks-one-piece-item.md, docs/memory/api/xero-one-piece-item.md
