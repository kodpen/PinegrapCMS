---
name: decisions-made-product-315
description: Decisions made, product part 315 (2026-12-23): cancelling the first order of a running subscription asks "Also cancel the subscription", ticked; a return only says the subscription runs
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-314.md`.

## What happens to a running subscription when its first order is cancelled? (owner, 2026-12-23, agent channel poll 392, message 6139)
- Before: a customer ordered a monthly product and changed their mind, the shop cancelled the order, the subscription stayed active and the card was charged a month later; nothing on the cancel said so (#18857, tried on a sandbox).
- Owner (2026-12-23): "İptal penceresi sorar, işaretli gelir". Not chosen: always cancelled together without asking; only a warning.
- So: when the cancelled order is the first order of a subscription (`subscriptions.order_id`) that is neither cancelled nor ended, the cancel window shows the switch "Also cancel the subscription", ticked; the shop may untick it.
- The return screen cancels nothing: it says the order's subscription is still running and links to it.
- Nothing is done backwards: the subscriptions of orders cancelled before stay as they are.

## What did the architect settle inside it? (architect, 2026-12-23)
- The subscription is cancelled at once, not at the period's end, by the move the Subscriptions screen's cancel makes: the driver's cancel, the event, the webhook and the e-mail are the same.
- A part cancel asks only for the subscription of a cancelled line (`subscriptions.order_item_id`). The cancel of a renewal order asks nothing.
- The answer is an argument of `process_order_cancellation()`. Where no window can ask, the default is the window's, the subscription goes with the order: the Orders list's bulk cancel, a customer's own cancel, the API's cancel.
- The API's cancel takes an optional field that keeps the subscription, and its `dry_run` names the subscriptions it would cancel; the schema and the MCP tool change in the same PR (`decisions-made-product-272.md`).
- A cancelled order that is restored does not reopen its subscription; the restore says so. Why: a card is not charged again without a person asking for it.

Related: docs/memory/commerce/subscriptions.md, docs/memory/commerce/order-cancel-commissions.md
