---
name: decisions-made-product-267
description: Decisions made, product part 267 (2026-12-20): Restore Order is refused for a cancelled order whose money went back in full; a new order is opened instead
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries.

## Can a cancelled order whose money went back be restored? (owner, 2026-12-20, agent channel poll 329, channel message 4591)
- Before (#17076): Restore Order on View Order, the API and the Workspace made it Complete again. Stock, event places, tickets, folder access, commissions and the gift cards it issued came back while the money stayed refunded; the confirm named only the stock.
- Offered: refuse; allow with a warning in the confirm and the API answer. Owner: "Reddedilsin".
- So: a cancelled order refunded in full is not restored. The button, the API and the Workspace answer that the payment was refunded and that a new order is opened to sell again. An unpaid order never counts as complete, and no ticket or commission comes back.
- A cancelled order whose money did not go back, or went back only in part, is restored as before.

## What is the architect's, not his?
- How "refunded in full" is read from the record (the refund status, the refunded amount against the total, gift card amounts returned to their cards), and the wording of the refusal.

Related: docs/memory/commerce/order-cancellation-flow.md, docs/memory/commerce/order-cancel-gift-cards.md
