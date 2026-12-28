---
name: return-mail-tick
description: "Tell the customer by e-mail" on a return, the line when the goods went to somebody else, "The money did not go to the buyer" on a refund by hand, the API's fields, which refund e-mail names its sum
module: returns, return_mail_tick
---

## When is the customer mailed about a decision or a refund?
- `view_return.php` draws a tick "Tell the customer by e-mail" above the buttons that write to the customer: Approve the Return, Approve Without the Goods and Reject the Return (one form), Refund Without the Goods, Refund the Money. On by default at every press; nothing is stored on the return. A refused post comes back with the tick as it was sent.
- Without an address or a site sender there is no tick but the sentence that the customer cannot be told.
- `pg_return_staff_move()`, `pg_return_waive_goods()` and `pg_return_refund()` read the option `notify`; left out they mail, as before. `mailed` is then null: nobody asked for the e-mail, and the notice says that none was sent.
- The form posts `notify_asked` beside the tick: a page drawn before it had the tick posts neither and mails as before (`pg_return_mail_asked()`).

## What stands beside the tick when the goods went to somebody else?
- "The goods went to …; the e-mail goes to the buyer, who paid." Somebody else (`pg_return_present_for()`): the delivery's name, else the name given in the cart, is neither the shopper's own word, the billing name nor the billing company.
- Symptom (#20735): the receiver of a present brought it back for a gift card; the buyer was mailed "refunded 89.90", money they never saw.

## Which refund e-mail names an amount?
- All but one: `driver`, `credit`, and a refund recorded by hand (`manual`), which adds "We gave the money back ourselves, for example by bank transfer." and the typed reference. The way itself is not asked or kept anywhere.
- A refund by hand whose money did not go to the buyer says only that the return is settled: no sum, no reference. `pg_return_refund_to_buyer()` decides for every door: what the press said, else whether the goods went to the buyer.
- An amount of 0 sends no e-mail; nor does an unclear answer.
- Decided: `workflow/decisions-made-product-379.md`. Symptom: for a day every refund by hand said "settled", so shops that pay back by bank transfer named no sum.

## Where does staff say it?
- "The money did not go to the buyer" under the e-mail tick of the Payment Refund card, shown while "Record a refund made another way" is chosen (or is the only way) and the e-mail is on. Ticked at first only when the goods went to somebody else; a refused post keeps it. Nothing of it is stored.
- The form posts `not_to_buyer_asked` beside it; a page drawn before it had the tick says nothing and gets the default.
- "Refund" and "The money went out: record it only" on View Order have no such tick: that money went back to the buyer's own payment. "Mark refund as processed" mails nobody.

## Which other doors write these e-mails?
- `POST /returns/{id}` and its connector tool: optional `notify` on approve, without_goods, reject and refund, true when left out; optional `money_to_buyer` on a manual refund, the same default as the screen when left out.
- `POST /orders/{id}/refund` with manual mails nobody, so it has no such field.
- Approve Selected on the Returns list and a change the Workspace assistant proposed always mail, the latter with the default. Create Return Label always mails its code. The request-received e-mail keeps its own tick ([[order-returns-staff-request]]).

## Tests
- `tests/return_mail_tick_test.php`, `tests/api_returns_test.php`.

Related: docs/memory/commerce/order-returns-panel.md, docs/memory/commerce/order-returns-refund.md, docs/memory/api/api-returns.md
