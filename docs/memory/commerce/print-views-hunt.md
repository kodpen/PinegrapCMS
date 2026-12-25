---
name: print-views-hunt
description: Bug hunt of what the panel prints (2026-12-11, PR #15103): printed order, packing slip, customer's invoice, barcode label, printed lists; the faults fixed, what read clean, what went to an issue
---

## What was read?
- `print_order.php`, `print_packing_slip.php`, `order_invoice_print.php`, LabelEditor `buildPrintHTML()` in `assets/js/backend.src.js`, `pg_list_table_printed()` and the printed-list export (`includes/fn/list_view_export.php`).

## What was fixed?
- The packing slip printed the order number unescaped. It now goes through `h()`.
- The packing slip's item heading sat in the body, so a long slip's later sheets had no heading. It is now a `<thead>` (`scope="col"`) and the rows a `<tbody>`.
- No print view kept a row together across sheets. A print rule now keeps on one sheet: an item row and the slip's form answers (`tr, fieldset`), the printed order's shipping card and totals (`.print-order-shipping-card`, `.print-order-totals`), and the invoice's lines, totals and each address (`tr,.totals,.addrs .col`).
- The printed order showed the shop's country as its stored code (`TR`). It now prints the name through `pg_order_view_country()`, as the packing slip does.
- Pinned by `tests/print_views_sheets_test.php`.

## What read clean?
- Access: `print_order.php` has the same gate as View Order (`validate_ecommerce_access()`); so has the packing slip, but for the "Packing only" right (`pick-pack-slip.md`). The invoice answers "Order not found." (404) for another customer's order.
- Money: the printed order prints every amount through `pg_order_money_symbol()`, and gift card balances stay base (decided, `order-currency-screens.md`). The invoice uses `pg_order_money()` or the visitor's currency.
- Card data on the printed order is masked for a user without card data rights, an unencrypted stored number included.
- Labels go through `lang()`; addresses and form values are escaped. The barcode label (`barcode-label-print-escaping.md`) and the printed-list export ticket (`list-view-export-printed.md`) read clean.

## What was left?
- Issue #15107: View Order (not the print view) shows an unencrypted card number in full to a user without card data rights.
- Nothing was printed in a browser; the sheet breaks are pinned in source only.
