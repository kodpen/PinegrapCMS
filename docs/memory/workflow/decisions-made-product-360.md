---
name: decisions-made-product-360
description: Decisions made, product part 360 (2026-12-25, architect), rules only: a customer's own cancel, a payment that returns late, an e-mail answer told in a channel, what stays on a moved record
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-359.md`.
- All of this part is the architect's and is written as rules only (`workflow/access-findings-off-github.md`).

## When may a customer cancel an order themself? (architect, 2026-12-25)
- Only while nothing of the order has been handed over, used or begun. One function answers with a reason; the order page, the customer's path of `process_order_cancellation()` and every door where a customer acts under their own sign-in ask it. An automatic void runs only after its yes. Staff, a staff key and the unpaid-order job are unchanged.
- A booking deposit's order: never, paid or not; the sentence links to the booking's own page.
- A form's fee: no. Deleting the form record still cancels its fee, as one named exception.
- Tickets and reservations: until the first begins or is used.
- A line delivered at payment (a file, a gift card's code, a licence key, a membership or access): closed once paid, open while unpaid.
- Goods: a tracking number, or a record that they left without a parcel. A mixed order: the strictest line decides and is named.
- No legal right goes: a withdrawal is a statement to the shop, and the sentence carries the link of "Withdrawal online" where that is on.

## Which return of a payment takes the money? (architect, 2026-12-25)
- Only a return or a notice whose reference is the order's own current one. A cart opened after its payment ran out lets go of that payment.
- A return with another reference captures nothing, writes nothing on the order and tells the buyer that nothing was taken.
- A late notice of money taken for a reference the order let go of never marks the order paid: it is given back where the driver can, and staff get one line.

## What of an e-mail answer is told in a channel? (architect, 2026-12-25)
- Its text only in the channel the conversation is kept in and in the person's own talk; elsewhere only that an answer was made or sent.
- A kind of change that no list names is told as unsaid; a test fails for a kind in neither list.

## What stays on a record moved to another account? (architect, 2026-12-25)
- This adds to `decisions-made-product-355.md`. Another person's unpaid fee order stays; an order cancelled earlier without a payment is let go of.
- The tracking code, the affiliate code and the referring address stay: staff see them as before, the new account never, and the move counts as no new arrival.

## What goes with a deleted contact's tax certificates? (architect, 2026-12-25)
- The rows go with the contact, and a contact's export and erasure carry them; an order keeps what it stored of the exemption on itself.
