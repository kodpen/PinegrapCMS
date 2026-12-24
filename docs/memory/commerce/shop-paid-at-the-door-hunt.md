---
name: shop-paid-at-the-door-hunt
description: Bug hunt (2026-12-24, #19390) of a shop paid at the door: returned parcel, half taken order, tracking number search, Payment Received's question; what read clean, what was left
module: cash_on_delivery
---

## What was the area?
- A shop most of whose buyers pay at the door, the `cod_code` event on: seven orders placed through the classic checkout on a sandbox, shipped, one refused, one half taken, one paid, the refused buyer ordering again; ERP on; Turkish and English.

## What was fixed?
- A returned parcel read "Delivered" on View Order and in the Orders list once the checkout's estimated day had passed, and stood under the quick filter Delivered beside "Payment on delivery", as if the carrier owed its money. It reads "Returned to sender" now (`order-screen-head.md`).
- Half of an order taken, the rest on a return invoice: the invoice was closed, but View Order named the returned goods as "Open on the invoice" with Record a Receipt; before the invoice was closed, View Order, Print Order and My Account asked for them as "Still to be paid". What went back is `pg_order_erp_returned()` (`erp/erp-order-part-payment.md`).
- The Orders search did not know a parcel's tracking number, which is what a carrier's list and a customer's call name. It finds the order now; the Tracking Code it searched before is the campaign's.
- Payment Received asked whether "the bank transfer" had arrived; for cash on delivery it names the amount collected (`pg_order_part_payment_question()`).
- The Status filter "Awaiting Bank Transfer" listed the orders paid on delivery under that name; it reads "Awaiting payment" while the event is on (`pg_order_page_list_awaiting_label()`).

## What read clean?
- No receipt, e-mail or classic order page says "paid" of an order that waits for its money; the refused order's cancel mail speaks of no refund.
- Cancelling the refused order: "No payment received", the stock back by the box's switch, the invoice's cancel or return offered next.
- The refused buyer's next order: same account and contact, nothing owed from the cancelled one.
- A part receipt and then the return invoice close the invoice, mark the order paid and bring the account to 0.
- Order Report and the list count unpaid orders and leave the cancelled ones out.

## What does not exist?
- An extra charge for paying at the door, and a limit by country, sum or product: Offline Payment has its switch, the per-order permission and the page's own setting only.

## What was left?
- Decisions: #19401 the invoice's payment method, #19402 many payments at once, #19404 the due date, #19405 orders with nothing to deliver.
- Held files: #19400 no review request, #19403 the Order View widget's timeline, #19406 the Geliver amount after a return invoice.
- The search box (Ctrl+K) does not find a tracking number.
- Not tried: a real carrier label, a texted code, a designed site's order page, a market's currency.

Tests: `tests/shop_paid_at_the_door_test.php`, `tests/order_list_quick_test.php`.

Related: docs/memory/commerce/cash-on-delivery.md, docs/memory/commerce/offline-payment-hunt.md, docs/memory/erp/erp-order-part-payment.md
