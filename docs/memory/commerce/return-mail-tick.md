---
name: return-mail-tick
description: "Tell the customer by e-mail" beside Approve, Reject and Refund on a return, the note when the order was a present, the API's notify, and which refund e-mail names an amount
module: returns, return_mail_tick
---

## When is the customer mailed about a decision or a refund?
- `view_return.php` draws a tick "Tell the customer by e-mail" above the buttons that write to the customer: Approve the Return, Approve Without the Goods and Reject the Return (one form), Refund Without the Goods, Refund the Money. On by default at every press; nothing is stored on the return. A refused post comes back with the tick as it was sent.
- Without an address or a site sender there is no tick but the sentence that the customer cannot be told.
- `pg_return_staff_move()`, `pg_return_waive_goods()` and `pg_return_refund()` read the option `notify`; left out they mail, as before. `mailed` is then null: nobody asked for the e-mail, and the notice says that none was sent.
- The form posts `notify_asked` beside the tick: a page drawn before it had the tick posts neither and mails as before (`pg_return_mail_asked()`).

## What stands beside the tick for a present?
- Where the return's delivery went to somebody else than the buyer (`pg_return_present_for()`: the delivery's name, else the name given in the cart, is neither the shopper's own word nor the billing name): the order was a present for that person, and the e-mail goes to the buyer, who paid.
- Symptom (#20735): the receiver of a present brought it back for a gift card; the buyer was mailed "refunded 89.90", money they never saw.

## Which refund e-mail names an amount?
- Only money known to have gone to the buyer: `driver` (their own payment) and `credit` (their account's store credit). A refund recorded by hand (`manual`), with or without a typed reference, says that the return was settled: nobody knows whom it went to. An amount of 0 sends no e-mail; nor does an unclear answer.
- Decided: `workflow/decisions-made-product-379.md`.

## Which other doors write these e-mails?
- `POST /returns/{id}` and its connector tool: optional `notify` on approve, without_goods, reject and refund, true when left out.
- Approve Selected on the Returns list and a change the Workspace assistant proposed always mail. Create Return Label always mails its code. The request-received e-mail keeps its own tick ([[order-returns-staff-request]]).

## Tests
- `tests/return_mail_tick_test.php`, `tests/api_returns_test.php`.

Related: docs/memory/commerce/order-returns-panel.md, docs/memory/commerce/order-returns-refund.md, docs/memory/api/api-returns.md
