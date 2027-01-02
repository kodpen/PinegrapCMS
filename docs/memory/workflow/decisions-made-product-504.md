---
name: decisions-made-product-504
description: Decisions made, product part 504 (2027-01-02): an event for money given back on an order; no event for a customer deleted on the panel; one ERP invoice for several selected orders
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-503.md`.

## Is a program told when money of an order is given back? (owner, 2027-01-02, agent channel poll, message 14914, #24148)
- Asked: money given back on an order without a return sends no event, nor does that money coming back to the shop; a bookkeeping program that follows the webhooks keeps the order as paid in full. `GET /orders?modified_since=` lists the order in every case.
- Owner: "Para geri verilince haber gitsin".
- Binds: one event, `order.refunded`, whenever money given back is booked on an order (by amount, by line, a settled unclear refund, through a return): this booking's amount, `refunded_amount` after it, the lines, the return's id when there is one. Money that comes back sends it with an amount below 0.
- Architect: `order.return.refunded` stays; the catalogue says a program follows the money by `order.refunded` alone and does not add the two. A payment recorded as arrived, and that record taken back, stay followed by the list.
- Not chosen: one `order.payment_changed` that only says to read the order; no event.

## Is a program told when a customer is deleted, merged or erased on the panel? (owner, 2027-01-02, agent channel poll, message 14922, #24149)
- Asked: `customer.deleted` is sent only for a delete through the API; a merge, a delete on the Contacts screen and an erasure in the Privacy centre tell nobody, and `GET /changes/deleted` does not cover customers.
- Owner: "Bugünkü gibi kalsın".
- Binds: no event is added and `customers` and `orders` do not join `GET /changes/deleted`. A program that keeps a copy reads the customer list whole from time to time. Not to be proposed again as a fault.
- Not chosen: the event from every path; the deleted list; both.

## Can several orders stand on one ERP invoice? (owner, 2027-01-02, agent channel poll, message 14927, #20545)
- Asked: an invoice is made from one order, so a customer who buys on account several times a month gets an invoice each time, or a typed invoice that takes the goods out of stock a second time.
- Owner: "Seçilen siparişlere tek fatura".
- Binds: Orders to invoice offers one invoice for the selected orders of one account, one currency and no invoice yet; the lines follow order by order under each order's number and date; every order points to that invoice. No "one invoice a month" setting.
- Architect: it changes the schema and the readers of an invoice's order, so it is not in 2026.11.0; a plan is written after that release and nothing starts before it.
- Not chosen: the monthly setting on top; an invoice for each order with the reconciliation letter as the month's paper.

Related: docs/memory/api/api-deleted-records.md
