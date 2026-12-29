---
name: erp-waybill-overview
description: Start file of the ERP delivery note (waybill) notes: what a note may list, one per address or part, its screens, its copies of names, and which file holds what
---

## What is a delivery note tied to?
- An order's address (`erp_waybills.ship_to_id`), or the whole order (0) for a counter sale or an order without an address. It moves no stock. The first one written fills the invoice's shipment date.

## What may a note list?
- One for each address, how the invoice is tied: `erp-waybill-per-address.md`.
- One for each part, its limit, cancels and refunds: `erp-waybill-in-parts.md`.
- Units that have not come in are on none: `erp-waybill-goods-not-in-shop.md`. Goods whose proof waits: `commerce/order-line-proofs-delivery-note.md`.
- What the save checks and fills: `erp-waybill-save-checks.md`.

## Which screens show it?
- The order's documents card and New Delivery Note: `erp-waybill-per-address-screens.md`.
- Where an order partly noted is still offered: `erp-waybill-missing-addresses-offered.md`.

## Which names does it print?
- The customer's as copied at the issue: `erp-waybill-customer-kept.md`. The issuing company: `erp-waybill-issued-by.md`. Countries: `erp-waybill-country-names.md`.

Related: docs/memory/erp/erp-edoc-overview.md, docs/memory/erp/erp-order-overview.md
