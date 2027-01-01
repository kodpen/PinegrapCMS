---
name: order-form-hunt
description: Bug hunt of the Order Form page and widget (2026-12-17): number of payments checked, drop-down donation priced after the market sync; what read clean, what was left
module: widgets_order_form
---

## Which files were read?
- `order_form.php` (the handler), `get_order_form.php` (classic page), `includes/fn/widgets_order_form.php` (the widget, [[order-form-widget]]), and the helpers they call: `pg_cart_posted_quantity()`, `pg_order_form_posted_quantity()`, `pg_parse_amount()`, `pg_market_cart_*()`, `validate_date()`.

## What is the number of payments now?
- `pg_of_payments_check($value, $credit_card, $gateway)` returns the number to store and the error: blank is no limit (0); a typed 0 is refused (`storefront-whole-number-boxes.md`); else 1 to 9 digits, "Number of Payments must be a whole number." otherwise; ClearCommerce 2-999 and First Data 1-99 while the card is a payment method.
- The handler stores that number, never the posted text. Symptom fixed: on any other gateway "3.5", "-2", "abc" or a blank box reached the unsigned `order_items.recurring_number_of_payments` after the line was added; a strict MySQL refused the update and the visitor saw "Query failed." with a line without its schedule in the cart.

## How is a drop-down donation priced now?
- `pg_market_cart_sync()` runs before `pg_market_cart_price()`, as on the product page: a cart still in the market the visitor left priced the line in that market's currency, and `add_order_item()` keeps a donation's amount as given.
- A donation whose price is 0 (its amount is typed on the list layout or the product page) takes the amount typed in the page's box (#22836, `product-page-donation-amount.md`). Before, it was refused as "not currently available".

## Which product does a refusal mean?
- The list layout shows its refusals above the whole form, so each starts with the product's name (`pg_of_refusal_named()`): stock, pre-order limit, forms, quantity, donation amount. Symptom: "Not enough stock. Available: 1" over five products (#20991). The drop-down layout has one product and says the sentence alone.

## What read clean?
- Products: only the page's own enabled group, enabled products, stock (`pg_cart_add_stock_refusal()`) on the check box, quantity box and drop-down; a deleted product left in the group has no selection type and is skipped.
- Quantities: 0, negative, decimal, "2,5", 10+ digits, arrays (`pg_liveform_single_values()`); donation amounts with site separators, negative ignored.
- Recurring period (fixed option list) and start date (ISO or site order, not in the past).
- Classic drop-down labels are escaped once (liveform prints option names raw); the widget decodes the symbol once ([[widget-currency-symbol-once]]).

## What was left, and why?
- A next page of 0 or a deleted one sends the visitor to the home page (`get_page_name()` gives ''); the add and skip redirects use `$_SERVER['HTTP_HOST']` where the error redirects use `HOSTNAME`. Behaviour, not a visible fault.
- The drop-down layout writes no customer schedule for a recurring product: the cart's schedule fields set it, as in the classic page.
