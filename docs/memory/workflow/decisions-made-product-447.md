---
name: decisions-made-product-447
description: Decisions made, product part 447 (2026-12-28): the installed panel turns with the device; what of a subscription's change enters 2026.11.0
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-446.md`.

## Does the installed panel turn with the device? (architect, 2026-12-28, #22872)
- Yes: the panel's manifest names no orientation, so an installed panel turns on a tablet or phone as it does in the browser. Before, it asked for portrait: a till, a table or the canvas stayed upright on a tablet lying on its side.
- The visitors' own manifest (App mode) is not touched.

## What of a subscription's change enters 2026.11.0? (architect, 2026-12-28)
- Under the owner's line that what lands in time is in the version (`decisions-made-product-415.md`): the customer's skip and change, the shop's skip and take back.
- The mail after the customer's own change (SS5a) and the change by staff, the API and the assistant (SS5b) each enter only if ready by 30 December 12:00Z, tried on a sandbox from the quote to the charge. A change that sends no mail is confirmed by its page, My Account shows the next charge, and the help text says so.
- One move for all subscriptions of a product (SS6) is in 2026.11.0 too, by the owner's word of 2026-12-30 on the open issues (`decisions-made-product-484.md`).
- The shop gets no bell line for a customer's change: the subscription's own screen shows it and the renewal's order names the new goods.

Related: docs/memory/commerce/subscriptions-change-shop.md, docs/memory/platform/app-manifest-name-icon.md
