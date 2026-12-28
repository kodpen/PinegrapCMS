---
name: order-returns-exempt-lines
description: What a customer may ask back, in My Account and over the API, of a product marked as having no right of withdrawal: a fault only, until the same last day; what the form says; staff not limited
module: return_exempt
---

## Can a customer return a product that has no right of withdrawal?
- For the shop's fault only: damaged, faulty, wrong item, not as described (`pg_return_reason_is_fault()`). Architect (2026-12-28): the mark closes a change of mind, whatever the shop's own return period is, as that is its promise for its goods in general; a fault is never closed.
- Before, My Account offered a made-to-order dress with every reason, while the online withdrawal page refused the same line (#22696).
- Its last day is that of every other line of the delivery. A product has no period of its own.

## Who answers?
- `pg_withdrawal_line_exempt()` says whether the line has the right: the product's mark of today, a donation and a payment on an account too, unless marked as a `purchase`. A line whose product is deleted keeps the right. It holds with the online withdrawal function switched off as well.
- `includes/fn/return_exempt.php` puts it to the reason, for both order pages of My Account, the storefront API and `customer_rules` of `POST /orders/{id}/returns`. `pg_return_order_lines()` gives each line `exempt`, without `$staff` alone.
- Staff, and an app that records for the shop, take any return as before.

## What does the form say?
- Beside the product: "No right of withdrawal: Made to order or personalised. It can be returned if it arrived damaged, is faulty, is the wrong item or is not as described." A layout saved before gets it through `__return_item_pieces_html`. It wraps by its own style: the starter theme keeps the cells of such a table on one line on a phone, and the sentence pushed the quantity box off the screen.
- Where every line that can still be returned is such a product, only the four reasons are offered. In a mixed delivery all are, and a request that names the product with another reason is refused with the same words; what was typed stays in the form.
- The API: 422 on `items`; `return_options` gives `withdrawal_exempt` with its label on the line, and `shop_fault` on the reason.

Tests: `tests/return_exempt_test.php`.

Related: docs/memory/commerce/product-withdrawal-mark.md, docs/memory/commerce/order-returns-customer.md
