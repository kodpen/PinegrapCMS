---
name: order-discount-donation
description: An order discount is not taken off a donation: what it is worked out from, which lines share it for the tax, orders placed before the rule, every caller of pg_tax_spread() with a discount
module: ecommerce
---

## What is an order discount worked out from?
- From the total of the active lines that are not donations (`products.selection_type = 'donation'`): a percentage is that share of it, a fixed amount is at most it. A cart of donations only gets 0 and the offer does not count as applied: not shown, not counted as used.
- The conditions keep reading the full subtotal: an offer's minimum cart amount and the step of a stepped discount count the donation.
- A donation line takes no share of the discount, so the tax spreads it over the other lines only.
- Owner (2026-12-23, agent channel poll 386): an order discount is not taken off a donation.

## Which orders keep the earlier sharing?
- Orders placed before the rule began on the site: their discount was worked out over all lines, and their tax was charged that way. The moment it began is kept in one `config_text` row.

Related: docs/memory/commerce/offer-donation-lines.md, docs/memory/commerce/order-totals-overview.md
