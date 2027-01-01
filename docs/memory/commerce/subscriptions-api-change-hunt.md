---
name: subscriptions-api-change-hunt
description: The bug hunt of a subscription changed from outside the panel (2027-01-01): the Site API, MCP, a proposed change, a customer's token; what was fixed, what read clean, what was left
module: subscriptions_operator, subscription_change_shop
---

## Which area was hunted?
- A store-run subscription skipped, taken back, changed, paused, resumed and cancelled over the Site API, over MCP and as a proposed change a person applies, each held against the panel's own door, with what the next renewals charge and which webhooks go out (#24026).

## What was fixed?
- An answer of the product's form sent to `POST …/change` as a list was kept as the word "Array" and went onto the next order; one without a `value` emptied the stored answer; of two for a field that takes one, the first was dropped. All three are 422 on `answers`.
- A day sent as 03.02.2027 was read in the site's date order, as 2 March where the month comes first. A day is YYYY-MM-DD alone.
- The rehearsal said `changed: true` for answers that already stand, the real call `changed: false`.
- A change of a paused subscription whose day has passed answered that day as `next_charge_at`; it is null, as on the `Subscription` object.
- The history on the Subscriptions screen showed "api: Shop (#5)" beside "Staff: admin"; it reads "Application: Shop".

## What read clean?
- On a sandbox over HTTP, with a stand-in for the charge. Each move in ten states (active, charge day, paused, paused past its day, past due, held, cancelled, nothing delivered, EUR, three payments): API, MCP and the proposal refuse with the panel's sentence. (confirmed 1, 2027-01-01)
- Up to three renewals after the moves took the amount, goods and day the API had answered: dearer and cheaper goods, two pieces, a told rise with a skip or a change behind it, EUR, the last of three payments, a pause across a skip.
- The same Idempotency-Key gives the first answer and writes once. Three skips and a pause at once: one skip, one pause.
- A card that waited while the API skipped, paused or changed is refused or out of date; a cancel still goes.
- Mails: a change, a cancel and the take back of a customer's skip; none for a skip or a pause. One webhook a move, none for a change.
- A customer's own token opens no such route: alone it is 401, and the storefront key lacks `customers:write`.
- With Commerce off the API moves and changes, as the Subscriptions screen does; an assistant has no such kind then.
- `view_subscriptions.php?id=` at 1,440 and 390 px, light and dark.

## What was left?
- The description of `GET /subscriptions` names the moves without skip, unskip and change: `includes/api/schema.php` was held by other PRs.
- Read only: a flow starts on what the shared writer announces, and a flow's assistant never applies a subscription change by itself (`ask_always`).
- Not tried: a real card payment, a sent e-mail, a live flow, a membership that ends in between.

Related: docs/memory/commerce/subscriptions-skip-change-hunt.md, docs/memory/api/api-customer-subscriptions.md, docs/memory/commerce/subscriptions-change-shop.md
