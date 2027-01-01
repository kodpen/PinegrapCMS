---
name: erp-order-card-returns
description: The order screen's documents card lists the return invoices of the order's invoice, on a shared one its own alone (number, day, amount, state, View) under the invoice, for whoever may open the ERP
---

## Where does an order show the return invoice of its invoice?
- In the documents card of the order screen, inside the Invoice step, under the invoice's own buttons: a row for each return with its number, day, amount in its currency, state and View (`erp_order_flow_returns()`, `erp_order_flow_returns_rows()`, `includes/erp/order_flow_returns.php`).
- Several partial returns stand oldest first. A cancelled return is listed too, as "Cancelled": its number stays in the register. `erp_invoice_returns()`, which counts what was taken back, leaves it out.
- Before, a return showed only as a button with its number in the step "Return or cancellation", which is there only for a cancelled or refunded order. A return given as store credit, or not paid back yet, was not on the order at all.

## And on an invoice of several orders?
- Only the returns that gave back a line of this order, a cancelled one too; one that names other orders as well says "this order's part" beside its amount (#24198). Before, the card listed another order's return as this one's, and the rows did not add up to "Credited on return invoices".

## Who sees it?
- Whoever sees the card: `view_order.php` draws it for a role below 3 or `manage_erp`, the ERP's own rule. A person with the orders right alone gets no card and no number.
- The read-only accountant sees the rows; View only reads.

## What does it cost?
- One read more on an order with an issued invoice, by `idx_parent_invoice`; none on an order without one.

Tests: `tests/erp_order_flow_returns_test.php`, `tests/plant_nursery_hunt_test.php`.

Related: docs/memory/erp/erp-order-documents-flow.md, docs/memory/erp/erp-order-cancel-and-refund.md
