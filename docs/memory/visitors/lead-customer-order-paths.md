---
name: lead-customer-order-paths
description: Every path that writes a complete order for a contact asks for the customer row: the counter sale and the marketplace import join the site checkout; why, the row's time, the repair step
module: lead_touch
---

## What is the rule?
- Architect (2026-12-18, agent channel message 3743): a customer is the contact's first complete or exported order or first paid sales invoice (`lead-sources-report.md`), whichever hand wrote it. Every path that writes a complete order for a contact asks `pg_lead_became()` for the customer row.
- The opposite of the lead side (`lead-earlier-act-own.md`), because the definitions differ: a lead is the person's own act on the site, a customer is a purchase. An invoice staff issue already makes a customer row (`pg_lead_became_invoice()`), and the reader (`pg_lead_customer_read()`) never looks at an order's type.

## What went wrong?
- A counter sale (`pg_local_order_complete()`: Create Order and `POST /orders`, `orders.type` `local`) and a marketplace order (`includes/api/outbound/orders.php`, type `marketplace`) are written complete with the buyer's contact and never asked. `pg_lead_touch_earlier()` counts them, so the contact's later site order got `not_first`: no customer row ever.
- What it meant: a lead who came by a form and whom staff sold to by phone or at the counter never counted under "Became customers" of the Lead sources report. With the ERP on the sale's paid invoice could make the row instead, which brings no revenue.
- Found by the check of #16469.

## What does the fix change?
- The counter sale asks when a contact is picked: after the order row has its contact and before the sale's invoice is issued, so the row is the order's and carries its revenue. A walk-in sale has no contact and does not ask.
- The marketplace import asks when the order has a contact. The row's time is the order's date, not the import's (a first connection imports months of orders), and the touches are the visits up to that date.
- Neither path calls `pg_lead_tie()`: the browser is not the buyer's.
- `pg_lead_touch_earlier()` stays as it is for the customer kind. With no tied visit the sale makes no row (`no_visit`) and the later site order stays `not_first`: it is not the contact's first order.
- Tests, red first: a counter sale for a contact with tied visits gives `mark`, the site order after it `already`; without tied visits `no_visit`, then `not_first`; the same for a marketplace order, with the row at the order's date; a walk-in sale does not ask. The PR lists every path that writes a complete order and says which asks.

## Do the contacts passed over come back?
- By the repair step of `lead-earlier-act-own.md`, given out after this fix has landed and covering both kinds in one step.
- Customer side: for each contact with tied visits and no customer row, its first complete or exported order of any type or its first paid sales invoice, whichever is earlier, judged as of that act's time: not a panel user, a tied visit started at or before it. The row is written with that time. Safe to run twice, no schema change.

## Where does it stand?
- Not in the code on 2026-12-18; given out after #16469 has landed (the same test file). Its PR adds the two paths to `lead-touch-save-paths.md` and removes this section.

Related: docs/memory/visitors/lead-earlier-act-own.md, docs/memory/visitors/lead-sources-report.md, docs/memory/visitors/lead-touch-save-paths.md, docs/memory/visitors/lead-sources-customer-rule.md
