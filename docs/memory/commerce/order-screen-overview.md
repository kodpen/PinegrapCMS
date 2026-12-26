---
name: order-screen-overview
description: Start file of the panel's View Order screen (view_order.php) memory: what each order-screen-*.md file holds, what binds every change, the code files, the tests
module: order_view, order_opened_earlier
---

## What is View Order?
- The panel screen of one order: the head with its pills and toolbar, the shipment cards, Payment, the documents card, and the side panel (Customer, Billing Information, Order Information). Page `view_order.php`; its pure text and row helpers `includes/fn/order_view.php`.

## What binds every change?
- Nothing the screen shows is taken away and Save writes what it wrote: `order-screen-redraw-rules.md`.
- Save and refund answer for a screen opened earlier (the `_was` fields): `order-screen-opened-earlier.md`.
- What a customer or a colleague typed is printed with `h()`: `order-screen-offer-code-escape.md`.

## Which file holds what?
- Head, title and the order, payment and shipping pills: `order-screen-head.md`; the buttons and the three-dots menu: `order-screen-toolbar.md`.
- "Shipment" cards and the line rows: `order-screen-shipment-card.md`; parcels, carriers and tracking numbers: `order-screen-shipments.md`; how dates and shipped quantities are read, and the cancelled order: `order-screen-shipping-input.md`.
- "Staff note" (the shop's own words, never the buyer's): `order-staff-note.md`.
- The offers applied to the order: `order-screen-applied-offers.md`.
- What a line says of a deleted calendar event: `order-screen-deleted-event.md`.
- Customer, Billing Information, Order Information and Payment with its totals: `order-screen-side-panel.md`.
- "Invoice and delivery documents": `erp/erp-order-documents-flow.md`; refunds and cancelling with the ERP on: `erp/erp-order-cancel-and-refund.md`; store credit: `erp/erp-store-credit-receipt-tie.md`.

## Where are the tests?
- `tests/order_view_*_test.php`, `tests/view_order_*_test.php`; the documents card in `tests/erp_order_flow_test.php`.
