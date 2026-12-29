---
name: order-largest-total
description: The largest order the shop accepts (PG_ORDER_AMOUNT_MAX, 10,000,000,000.00), how the figure was reckoned, which amounts of an order keep a lower limit because their column is still 32-bit
module: order_checks
---

## What is the largest order?
- `PG_ORDER_AMOUNT_MAX` (`includes/fn/order_checks.php`): 1,000,000,000,000 minor units, 10,000,000,000.00. `pg_order_total_refusal()` refuses a subtotal or total above it before the payment, on the site, at the storefront API's confirm and at the counter sale.

## How was the figure reckoned?
- A signed bigint and a 64-bit PHP int end at 9.2 × 10^18, a JSON number read by JavaScript is exact to 2^53 - 1 = 9,007,199,254,740,991.
- 9,007 orders of the largest sum still add up exactly in a report read by JavaScript, and one times a rate of six decimals (10^18) fits a bigint before it is divided.

Related: docs/memory/release/columns-open-issues-step.md, docs/memory/commerce/submit-order-checks-split.md
