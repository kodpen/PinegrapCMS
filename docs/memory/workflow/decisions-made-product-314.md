---
name: decisions-made-product-314
description: Decisions made, product part 314 (2026-12-23): an affiliate switched off (Approved off on Edit Contact): the offer code goes off with them, what they are owed stays shown; a fully returned order
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-313.md`.

## Does a switched-off affiliate's offer code stop giving its discount? (owner, 2026-12-23, agent channel poll 390, message 6093)
- Before: with "Approved" off on the affiliate's contact, an order through them earned no commission, yet their link and code went on giving customers the group's offer (#18839).
- Owner (2026-12-23): "The code goes off with the affiliate". Not chosen: the code stays on, as today.
- So: switching the affiliate off sets their codes `enabled = 0`, switching them on sets `enabled = 1`; every code of the affiliate follows. Edit Contact says so beside the switch.
- Nothing is done backwards: the code of an affiliate already off stays as it is until the switch is next used. A code's use never looks at the affiliate.
- Architect (2026-12-23): no column remembers a code switched off by hand, so switching the affiliate on again opens it too; the sentence on the screen says it. Why: a column for that one case is not worth a schema step.

## What does a switched-off affiliate still see? (architect, 2026-12-23, #18839)
- Architect (2026-12-23): My Account goes on showing what they are owed, without the link, with one sentence that the affiliate is not active, while pending or payable commissions exist. Why: money owed to a person is never hidden from them.
- Recurring commissions from earlier sales go on as before; Edit Contact says so beside the switch. Only the words are new.

## What happens to the commissions of an order returned in full? (architect, 2026-12-23, #18838)
- Architect (2026-12-23): once the refunds of an order's returns reach its total, its pending and payable commissions are voided as a cancellation voids them, with the same `status_before_cancel` marker, and its recurring profiles stop as on a cancel.
- A paid commission stays; a partial refund moves nothing.
- Why no new decision was needed: a commission is not paid for a sale that did not happen, and a full refund on the order screen already cancels the order and voids it. No new status, no column.
