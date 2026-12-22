---
name: order-receipt-unshipped-recipient
description: Items that are not shipped (ship to 0) have no recipient row; the HTML order receipt reads an empty one instead of writing 21 PHP warnings a copy (#17994)
---

## Why did the HTML receipt of an order with a digital product write PHP warnings?
- `get_order_receipt.php` loops over the order's `ship_to_id` values. Items that are not shipped sit under 0, which has no `ship_tos` row, so the query gave `null` and each recipient column read from it warned ("Trying to access array offset on null").
- Now a missing row reads as an empty recipient: every column of the query as `null`, `mysqli_fetch_assoc($result) ?: array_fill_keys(array_column(mysqli_fetch_fields($result), 'name'), null)`. The page's HTML is the same: `null` is what the missing row gave.
- It wrote 21 warnings a copy on PHP 8.3; 0 now.

## Which other pages loop over the recipients, and how do they read ship to 0?
- The same empty row: `get_shopping_cart.php`, `get_express_order.php`, `get_order_receipt_in_plain_text.php` (`cart-express-order-warnings.md`, which says why `null` and not `''`).
- Without a guard: `get_order_preview.php` (built-in layout), the same 21 warnings a visit; the same line fixes it (#18024).
- A default for each column (`?? ''`): `get_view_order_screen_content.php`, the customer's order view.
- A `LEFT JOIN` from `order_items`, so a row always comes back: `view_order.php`, `print_order.php`.

Tests: `tests/order_receipt_unshipped_warnings_test.php`.

Related: docs/memory/commerce/order-preview-receipt-warnings.md
