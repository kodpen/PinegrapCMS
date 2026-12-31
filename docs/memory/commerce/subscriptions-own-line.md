---
name: subscriptions-own-line
description: The line a subscription is renewed by: subscriptions.quantity and line_answers, NULL for the first order's line, the one place every reader asks, and what stays the first order's
module: subscription_line
---

## Which product, quantity and answers does a renewal take?
- The first order's line, until the row has a line of its own: `subscriptions.quantity` (NULL for none) with the row's `product_id`, and `subscriptions.line_answers` (JSON; NULL the first order's answers, `[]` none). Schema decision: `workflow/decisions-made-schema-136.md`.
- A `product_id` other than the line's says nothing while `quantity` is NULL, so whoever changes the product writes the quantity with it.
- The first order is never written: it says what was bought that day.
- Another quantity of the same product is taxed as the cart taxes it, at the rate the line was sold at and in whole units of the money; a share of the first line's tax would leave 8.33 yen. The first order's own quantity keeps its tax to the minor unit.
- The two columns are written by a change in My Account or by the shop (`subscriptions-change.md`, `subscriptions-change-shop.md`); a row never changed reads the first order's line.

## Where is it read?
- `includes/fn/subscription_line.php` alone. `pg_subscription_renewal_first_order()` hands on the own line, so the charge, the renewal order and its answers follow it.
- The price notice run and the address preview: `pg_subscription_line_of_row()` over the columns of `pg_subscription_line_columns_sql()`.
- Names and codes: `pg_subscription_product_name_sql()` and `pg_subscription_product_code_sql()`; both need the alias `s`. An order's line that is no subscription yet passes false.
- `tests/subscription_line_test.php` fails for a `subscription*.php` query that takes the first line's price, quantity or name without it.

- The shop's view of the answers: `pg_subscription_answers_rows()` (`subscriptions-answers.md`).

## How is an own line priced?
- Same product: the first line's price and rate, the tax moved with the quantity.
- Another product: today's price for this customer and today's rate, as the notice run works them out, so the amount told and the renewal's line are one figure.
- The last renewal's line counts only with the same product and quantity.

## What stays the first order's?
- The recipient (or the chosen address), the shipping form's answers, the payment schedule, the billing details and the affiliate's commission amount.

## Is it personal data?
- `line_answers` is emptied by the erasure with the card, and handed out with the subscriptions of the export.

Related: docs/memory/commerce/subscriptions-renewal.md, docs/memory/commerce/subscriptions-skip.md, docs/memory/commerce/subscriptions-overview.md
