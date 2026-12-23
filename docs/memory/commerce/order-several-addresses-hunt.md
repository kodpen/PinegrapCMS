---
name: order-several-addresses-hunt
description: Bug hunt of one order sent to several recipients (2026-12-23, PR #18493), from the cart to the invoice, delivery note, labels, reports and Site API; the faults fixed, what read clean, what was left
---

## What was read?
- An order for three recipients (two with one name, one "myself"), with one line that needs no shipping: cart, address, arrival date and method per recipient, charge, tax, offers, gift card, preview, receipt and its e-mail, My Account, View Order, printed order, packing slip, labels, tracking, Mark as shipped, returns, stock, ERP invoice and delivery note, shipping report, export, Site API.

## What was fixed?
- The customer's printed invoice showed the first address only, with all tracking numbers together (`order-invoice-print.md`).
- The delivery note of an order said that all goods go to the first recipient (`erp/erp-internal-waybill.md`).
- The invoice screen's hint to write the carrier on a shipping method named the first recipient's method. It now names the one the carrier is read from: `erp_order_shipment_pick()`, shared with `erp_order_shipment()`.

## What read clean?
- On a sandbox: View Order, the order in My Account, the printed order and the packing slips put each line with its person, and the sums agree.
- In the code: discounts per recipient, order export, order report, shipping report, legal documents, shipping import, bulk mark, stock pickup, pick waves, label drivers, order history, webhooks, messages.

## What was left?
- The order timeline says Delivered when the first parcel arrives, whichever address it went to (`order-view-timeline-invoice-card.md`).
- One delivery note covers all the addresses and also lists goods that need no shipping (one open note per order, `erp/erp-internal-waybill.md`).
