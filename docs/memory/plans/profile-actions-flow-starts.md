---
name: profile-actions-flow-starts
description: Plan PF: the seven e-mail campaign profile actions without a flow start get one, the e-mail box fills their fields and the two subscription links at send, their profiles convert; decisions and steps
priority: 6
---

## Why?
- Seven automatic e-mails can be set up only as a campaign profile: cart left, review request, product ordered, store credit ending, bought access ending, subscription price changed, subscription changed. A site with no profile left has no profile screen (`core/campaign-profile-screens-left.md`), so there the panel cannot set them up at all.
- A flow's e-mail cannot carry a subscription's card link or confirm link: they were kept out of the event so that no webhook subscriber reads them.
- Owner (2026-12-30, `workflow/decisions-made-product-487.md`): flows learn these seven before 2026.11.0 is cut; no door back to the profile screen.

## What is decided? (architect, 2026-12-30)
- Each action is an event of its own, announced from the one place its profile is asked today, so every condition that place holds counts for a flow too: `profile-actions-flow-starts-events.md`.
- The events are for flows alone: no webhook, nothing in `includes/api/`.
- None of the seven is dropped over a flow's starts an hour: they wait in order as a join does (`workspace/workspace-flows-starts-wait.md`). A pass tells many people at once (a price change to every subscriber of a product, a course whose buyers end on one day); a profile had no limit.
- The fields a profile's text uses are built by the e-mail box at send, from the record as it stands then, with the action's own functions; a link that opens something of the customer's is built only there: `profile-actions-flow-starts-mail.md`.
- No schema: state is the run's start key, the passes' own times in `config_text` and the start box's settings.
- Not here: the booking reminder (made from Settings › Bookings › Messages) and a wait before an event's end.

## Which steps are there?
The plan's holder marks lines `free`; a line without the word waits. Red tests first; a step reads its design file and its action's memory first.
- PF1 (M) `free` The frame and the subscription family: the seven events, the start box's catalogue, outputs and waiting rule; the e-mail box's record fields for `subscription.failed`, `.renewed` and `.cancelled`; the "Add value" group; the not-due line. Screen check.
- PF2 (M) `free` after PF1: `subscription.price_changed` and `subscription.updated` announced; their fields.
- PF3 (M) `free` after PF1: `order.product_ordered` and `order.review_due`.
- PF4 (M) `free` after PF1: `order.abandoned` and `credit.expiring`.
- PF5 (M) `free` after PF1: `access.ending` with the box's days. Screen check.
- PF4b (S) `free` after PF4: a flow's message to a left cart is a recovery touch (`profile-actions-flow-starts-rulings.md`).
Steps PF2 to PF5 run side by side: each keeps to its action's files and a file of its own for its fields.
- PF6 (M) `free` after PF2-PF5 and PF4b: the converter learns the seven and counts the fields PF1 to PF5 fill as filled; the update step that marks a new conversion; the dry-run report (`core/campaign-profile-overview.md`, "How is a new part added?").
- PF7 (M) `free` after PF2-PF5, beside PF6: the doors. A ready recipe for each of the seven in the quick setup; a warning's link to My Campaign Profiles leads to its recipe where no profile is left. Screen check.
- PF8 (S) after PF6 and PF7, by the architect: `core/campaign-profile-flow-map.md`, `-gaps.md`, `-screens-left.md` and the overview written anew, the agent guide's and the user documentation's lines, these files deleted.

## What may no step do?
- Announce an event from a second place, or put a link or a field built at send into an event, a start value, a `{{…}}` value or a webhook.
- Teach the converter an action before its start fires (PF6 comes last): a profile turned into a flow that never starts sends nothing.
- Between PF1 and its own step a start is listed and stays silent on `development`; no issue is opened for it.
