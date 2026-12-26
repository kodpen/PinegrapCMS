---
name: order-returns-without-goods
description: Refund without the goods: a return whose goods are not wanted back (arrived dead or broken), how it is told apart without a column, the mail, the refund, stock, Profit and loss, API
module: returns, returns_goods_report
---

## What is it, and where is it said?
- Architect (2026-12-25, #20553): staff's call on every reason; before, dead goods had to be marked as received back.
- View Return: "Approve Without the Goods" beside "Approve the Return" on a request; "Refund Without the Goods" on a return approved the usual way with nothing sent yet, with the note to the customer shown again (it may say where to send them). Both: `pg_return_waive_goods()`. The refund form opens at once.
- API `POST /returns/{id}` `action` `without_goods` (field `note`), then `refund` from approved; `OrderReturn.without_goods`. Assistant: `status` `without_goods`. Every `order.return.*` event carries `without_goods`.
- It counts for every line. Some goods wanted and some not: two returns; the screen says so.
- Not offered once the parcel is on its way, nor on a cancelled order (it promises a refund that is never made there). A counter sale's return is received at once, so it never meets the choice.

## How is it told apart, with no column and no status value?
- `pg_return_without_goods()` is the one rule. Once refunded: `refunded_at` set and `received_at` 0, which no other return has.
- Between the approval and the refund: the line of the audit trail (`goods`: `wanted` to `not_wanted`), written in the transaction of the move, so without the line the move does not stand. Read by `pg_return_goods_waived_at()`; a list reads it in one query (`pg_return_rows_waived()`, key `goods_waived_at`).
- The audit trail keeps lines at least a year: a return left approved longer than that reads as an ordinary approval again.
- `received_at` wins: a parcel that comes all the same is marked as received and is a return like any other.

## What does the customer read?
- The approval e-mail, or "Nothing to send back" when the approval went out before, and the order page say that nothing has to be sent back: no address, code, carrier, label or who pays the way back, and no "I have sent it". A page opened before is refused when that button is pressed.
- The refund e-mail does not say that the items were received.

## What follows?
- Refund: `pg_return_can_refund()`, the same amount and methods as for a received return. A refund the payment service refuses puts the return back to approved.
- Due 14 days after staff said so, with the daily reminder.
- No stock moves; a later cancel of the order does not put the refunded units back (`pg_return_stock_settled()`). An ERP return invoice of an order moves no stock count either.
- Pieces are held while approved and once refunded; closed before the refund, they are free.
- Returns and Edit Product count the units apart from what came back ("Refunded without the goods"); Profit and loss counts them as goods lost: `erp/erp-profit-goods-lost.md`.
- Points, store credit, commissions, reviews, tickets and pre-order places read `refunded_at` and need nothing.

Tests: `tests/returns_without_goods_test.php`, `tests/erp_profit_goods_lost_test.php`.

Related: docs/memory/commerce/order-returns.md, docs/memory/commerce/order-returns-refund.md, docs/memory/commerce/order-returns-closed-taken-up.md
