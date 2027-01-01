---
name: refund-by-lines-no-erp-hunt
description: Bug hunt of a refund by its lines on a shop without the ERP module (2027-01-01): a payment service's stand-in, the till, the Site API and an assistant's card; what was fixed, read clean, left
---

## What was the area?
- One order refunded line by line until nothing is left, cancelled, restored and refunded again, with the ERP module off: a product in three units, a variant, a set, a pre-order, a product that opens a folder, a gift card line, with a discount, shipping, tax and a part paid by gift card.
- On a sandbox, against a local stand-in for Stripe that answers, answers late, drops the answer, refuses, gives back less, and sends its message before the answer.

## What was fixed (#24053)?
- A service that gave back less than asked was booked, and told to the buyer, with the asked sum: [[order-refund-attempts]].
- An order cancelled while a refund of its gift card line waited, and was refused or unclear, kept a valid gift card.
- An order cancelled while all of its money was on the way back asked for that refund for good, and the buyer was not told of it.
- The API took 1.5 units: the money of 1.5 went back, one unit stopped waiting ([[order-refund-lines-without-erp]]).
- Units refunded one by one left a cent or two on about one order in five, which then never closed.
- "Send It Again" of the last money left the order "Completed": [[refund-came-back]].

## What read clean? (confirmed 1, 2027-01-01)
- Money, stock, a set's parts, points, folder days and the sold gift card after every step, also after a cancel and a restore; "Put back into stock" switched off and a cancel later.
- 159 orders at odd prices, refunded in random parts by the service and from the till, all end at 0 and close.
- The window, View Order, the buyer's page and e-mails, the API's answer and its dry run name the same sum and lines.
- The same Idempotency-Key twice, three calls at once, four presses at the till: each unit once.
- A lost answer: held at every door, settled by asking or by the service's message, also on an order cancelled meanwhile.
- An assistant's card whose order was refunded on View Order before the press sends nothing.
- Without the right to orders neither the window nor the save opens.

## What is left?
- A return's refund booked the asked sum where the service gave less: fixed in #24095 ([[order-returns-refund-given-less]]).
- After a lost answer, a service that lists another sum stays unclear; "I Checked: It Went Out" books the asked sum.
- Not tried: a real payment service, a product with a form or a proof, an app connected over MCP. iyzico, PayTR and PayPal over HTTP: `shop-new-year-untried-hunt.md`.

Related: [[payment-refunds]], [[counter-sale-refund-by-lines]]
