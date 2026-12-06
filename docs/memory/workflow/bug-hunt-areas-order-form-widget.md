---
name: bug-hunt-areas-order-form-widget
description: The bug hunt of the Order Form system widget and its handler order_form.php (2026-12-06, PR #13901): products outside the page's group, a drop-down donation's currency, the stock cap; what read clean
module: widgets_order_form
---

## Which area was hunted?
- The Order Form system widget (`includes/fn/widgets_order_form.php`, [[order-form-widget]]) and the handler it posts to, `order_form.php`, with `tests/order_form_widget_test.php`.

## What did the hunt's PR fix?
- The drop-down layout ordered any enabled product whose id was posted, of another group or of none (a product sold only on a members' page among them). `order_form.php` now looks the product up in the page's own group, and both layouts only while that group is enabled, as the page draws them; anything else is "not currently available".
- A drop-down donation's line was the base price in minor units, stored as is in a cart of another market's currency. It is now `pg_market_cart_price()` times the quantity, as `add_order_item()` prices any other line.
- A quantity past the stock of a product that tracks it with no back orders was added, and the cart lowered it later. Both layouts now refuse it with "Not enough stock. Available: {var:1}" (`pg_cart_add_stock_refusal()`, the product page's rule); a check box tests the default quantity.
- Tests: `tests/order_form_hunt_test.php` (guards on the handler's source; no database in CI).

## What read clean?
- The widget's flags, row flags and tokens against the classic `get_order_form.php`: available test, out-of-stock words (list: tracked and none left; drop-down: also no back orders), prices with offers and member prices (`get_discounted_product_prices()`), the donation row with no price, controls renamed per product and filled from the refused post, the recurring schedule, the recipient choice, the page row written only from the widget's own keys.
- The handler's single values, the quantity read with the site separators, the recurring schedule checks, the recipient check, the gift card unit limit.

## What was left?
- A market's fixed price is not shown in the widget's prices: `prepare_price_for_output()` takes no product (known, [[market-prices]]).
- The product page's donation has the same currency fault: issue #13904.
- Two Order Form widgets on one page share the page's one `order_form_pages` row; the last drawn wins.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/designer/order-form-widget.md
