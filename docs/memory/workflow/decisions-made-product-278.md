---
name: decisions-made-product-278
description: Decisions made, product part 278 (2026-12-22): an order follows its ERP invoice back to awaiting payment when the receipt that paid it is cancelled; Payment Received can be taken back by hand
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-277.md`.

## Does an order stay paid when the receipt that paid its invoice is cancelled? (owner, 2026-12-22, agent channel poll, message 5153)
- Before (#17597): `erp_invoice_refresh_paid()` marked a bank transfer order paid when its invoice became paid (`pg_order_mark_paid()`), and nothing wrote `orders.paid_at` back. A receipt recorded on the wrong customer and then cancelled left the invoice partly paid and the order "Paid": in "To ship", with its automatic label on the way and the payment shown as received on the customer's order page. "Payment Received" pressed by mistake on the order screen could not be taken back either.
- Asked with three choices: the order follows its invoice back; the order stays paid and the cancel says which order still reads paid; only an order the receipt itself marked goes back (a new column to keep who marked it). Owner: "Sipariş faturasını izlesin".
- Decided: when an invoice stops being paid, its order waits for its payment again (`paid_at` 0), also when staff had pressed Payment Received themselves; one press marks it again. No schema change.
- Staff can take "Payment Received" back by hand on the order screen.
- What ran at the payment stays: the automatic invoice, a label already made, a form record, a booking deposit, the accounting sync. Nothing is undone behind anybody's back but the paid mark.
- Why not "stays paid": the person who cancels a receipt may have no right on orders, and goods sent unpaid cannot be called back; a wrong return to waiting is one press to correct.

## How did the architect settle the rest? (architect, 2026-12-22)
- One place decides: `erp_invoice_refresh_paid()`, inside the same transaction, for every way an invoice stops being paid (a cancelled receipt, a removed settlement, a bounced cheque). The same gate as the marking: an `Offline Payment` order.
- The Site Log gets a line of its own, through `lang()`, as `pg_order_paid_log_text()` gives for the marking.
- The cancel's confirmation names the order that will wait again, and its result links to it.
- Taking the mark back by hand asks the right the marking asks, only while the order reads paid and is an `Offline Payment`; a refunded or cancelled order is refused.
- An order already sent goes back to waiting as well: it is unpaid, and the screen should say so.

Related: docs/memory/erp/erp-awaiting-transfer-orders.md, docs/memory/erp/erp-receipt-corrections-and-gift-card.md
