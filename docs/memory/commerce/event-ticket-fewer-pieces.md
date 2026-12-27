---
name: event-ticket-fewer-pieces
description: The rule for making an unpaid order's event reservation smaller (plan timed-entry-tickets, step TT8b): when it is refused, how the amounts are worked out, what the buyer is told
---

## May an unpaid order's reservation take fewer pieces?
- Not built yet: step TT8b of `plans/timed-entry-tickets.md`. Until then the order is cancelled and placed again.
- Architect (2026-12-27): only while the order awaits its payment, from one piece up to one fewer than now; staff who may edit the order, never the buyer.
- Architect (2026-12-27): the line is worked out again for its new quantity from the order's own stored unit price and rate, by the function that made it, so the order equals one placed with that quantity; never the old total less a share. The totals equal the sum of the lines.

## When is it refused?
- An invoice or delivery note was issued: the sentence says that the invoice is corrected by the ERP's return, with its link. A counter sale with the ERP on always has one.
- Any money was received (a deposit, a part payment) or a payment is under way: that is the refund's way.
- A discount, an offer on the line, a gift card, reward credit, a surcharge or an instalment charge, a marketplace order, a ticket already checked in.

## What does the buyer get?
- The mail's tick is on, and the mail names the new amount owed: a payment link or bank instructions sent for the old total must not stay payable at it.

Related: docs/memory/commerce/event-ticket-kinds.md, docs/memory/commerce/event-refunded-places-read.md
