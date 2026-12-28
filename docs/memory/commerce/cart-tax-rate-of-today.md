---
name: cart-tax-rate-of-today
description: Cart widget tax after a tax zone's or a product's rate changed: the rate a line was charged at is compared with what the order's own address gives now, a buyer abroad keeps their zone's rate
module: widgets_cart
---

## How does the cart know that its stored tax is of an old rate?
- `pg_cart_tax_lines_today()` (`includes/fn/widgets_cart.php`) gives each line the rate the checkout would take now, by the rules of `update_order_item_taxes()`: the recipient's address, else the billing one, the product's own rate and class, an exempt order, the reverse charge.
- `pg_cart_estimate_line_taxes()` compares it with `order_items.tax_rate`. A line charged at another rate is stale, and the whole cart is previewed on the rates of now.
- A buyer abroad keeps their own zone's rate: it is what their address gives. When that zone's rate changes, the cart shows the zone's new rate, not the default country's.
- A recipient's address can be on the checkout's form only, not in `ship_tos`: such a line is trusted at any rate in use (every zone's and listed rate, and 0) and previewed on the billing address (`pg_cart_line_today_rates()`, pure).

## When does the cart call its tax an estimate? (#21217)
- "Estimated, final at checkout" stands under the tax, and the notice says it, while the figure is the preview or no address of the buyer stands behind it (`pg_cart_tax_is_estimate()`). Once the checkout took the tax on the buyer's address and it still fits the cart, neither does.
- The shop's default country alone is nobody's address (`pg_cart_billing_is_buyers()`): opening the express order page writes it on the order, tax included, before anybody typed anything (tried on a sandbox).
- The classic cart, the mini cart and the saved cart print no tax, so they say nothing.

## Does the classic cart have the same fault?
- No: `get_shopping_cart.php` shows no tax figure, only the note that taxes are not included.

## What was the symptom? (#18556, PR #18719)
- Zone at 18, 3 × 50.00, the checkout opened and left: Tax 27.00. The zone set to 20: the cart went on showing 27.00 and 177.00 until a checkout page was opened, which charged 180.00.

Tests: `tests/cart_tax_estimate_test.php`, `tests/cart_tax_says_estimate_test.php`.

Related: docs/memory/commerce/cart-tax-estimate.md, docs/memory/commerce/tax-rate-changed-hunt.md, docs/memory/commerce/product-tax-rate.md
