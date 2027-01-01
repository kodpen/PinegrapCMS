---
name: order-largest-total
description: The largest order the shop accepts (PG_ORDER_AMOUNT_MAX, 10,000,000,000.00), its reckoning, why the live columns are asked, which places follow it, which amounts keep a lower limit
---

## What is the largest order?
- `PG_ORDER_AMOUNT_MAX` (`includes/fn/ecommerce.php`): 1,000,000,000,000 minor units, 10,000,000,000.00. `pg_order_total_refusal()` (`includes/fn/order_checks.php`) refuses a subtotal or total above it before the payment, on the site, at the storefront API's confirm and at the counter sale.

## How was the figure reckoned?
- A signed bigint and a 64-bit PHP int end at 9.2 × 10^18, a JSON number read by JavaScript is exact to 2^53 - 1 = 9,007,199,254,740,991.
- 9,007 orders of the largest sum still add up exactly in a report read by JavaScript, and one times a rate of six decimals (10^18) fits a bigint before it is divided.

## Why ask `pg_order_amount_max()` and not the constant?
- The files of a version land before its upgrade runs, and the upgrade can pause between two tables: until every column of `pg_order_amount_columns()` is bigint the answer is 21,474,836.47, as before; also on a 32-bit PHP, or when a type cannot be read.
- A new column that takes part of an order's total is added to that list. A total up to 21,474,836.47 asks the database nothing.

## Which places follow it?
- The fee of a form (`pg_form_fee()`), a donation line (half of it, `pg_donation_amount_max()`), a subscription's changed amount, the cart lines, form fees, visits and commissions of a base currency move.
- The API's literal 1000000000000: `received` of a counter sale, `amount` of an order refund and of a return; the document cannot follow the columns, the order's own total bounds them.
- The buying rhythm's walk keeps an order's amount as a double (exact to 2^53) in a 21-byte record; `PG_CUSTOMER_RHYTHM_STATE_VERSION` is raised when the record changes, or the walk reads an old file in the new shape.

## Which amounts keep a lower limit?
- A product's price, compare-at price and extra shipping cost, a variant's and a market's price: 21,474,836.47 a unit (`PG_PRODUCT_PRICE_MAX`), refused with words that name the largest one (`pg_product_price_too_large_text()`, #24235). A larger line is made with the quantity; the ERP's own lines have no such limit.
- A gift card and store credit: 42,949,672.95 a card (INT UNSIGNED). A refund to store credit above it is refused with words and undone whole; several cards pay a larger order.
- An offer's fixed amount and a booking service's price: 21,474,836.47, their forms refuse more. Shipping rates and a container's cost: 42,949,672.95 (INT UNSIGNED); the shipping methods list, the full shipping form (its bands' subtotals too), the zone form and the container form refuse more.
- `customer_rhythm.avg_order` (INT UNSIGNED): a customer whose average order is more has it kept at the top; the API answers `average_order` null then.

## What of the payment provider?
- No limit a provider is kept here: its own refusal is shown to the shopper and the order stays unpaid.

Related: docs/memory/release/columns-open-issues-step.md, docs/memory/release/order-amounts-bigint-step.md, docs/memory/commerce/submit-order-checks-split.md
