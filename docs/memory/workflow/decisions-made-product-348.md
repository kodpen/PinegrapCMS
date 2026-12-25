---
name: decisions-made-product-348
description: Decisions made, product part 348 (2026-12-25, architect): a backup or import cut off, a campaign after an event's end, a text to people who reserved, a deleted user's records and unpaid fee
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-347.md`.
- All of this part is the architect's, settled on a coordinator's question; none is an owner decision.

## What does the nightly backup do when the host cuts it off? (architect, 2026-12-25, #20218, #20395)
- It goes on where it stopped at the next run, as the update's own backup step does.
- A backup that is not whole is never listed, offered for download or sent to remote storage as a backup. System Status says when the last whole backup is older than expected (the owner's month of 2026-11-09 stays that age); the administrators are told once per gap.

## What does an import do when it is cut off? (architect, 2026-12-25, #20218)
- Contacts, users, products, submitted forms and key codes are imported in slices, as Content Import is. A cut import says how far it came and offers to go on from that row; going on never writes a row twice.
- The same file started anew while a cut one waits asks whether to go on or to begin again. The API answers with the rows done and the same way to go on.
- A place that cannot be kept without a column is asked of the architect.

## Can a campaign profile count from an event's end? (architect, 2026-12-25, #20278)
- Yes, "after the event's end" is one more base; "before the end" is refused. An all-day event ends with its last day, a series by each date's end. A changed event moves the waiting messages by the end too.
- "At the end", "N after the start" and "N after the end" become flows (`workspace/workspace-flows-delay-after.md`); one over 90 days stays a profile. The column: `decisions-made-schema-111.md`.

## Who is told by text that a reserved event changed? (architect, 2026-12-25, #20278)
- "Notify the people who reserved" texts somebody whose order has no e-mail address, only where the site already sends an order's notices by SMS; it is a notice about their own booking, never a campaign.
- The count says how many were told by e-mail and by text, and lists the rest with their number.

## What does the question before deleting a user say about their records? (architect, 2026-12-25, #20374)
- How many records of the person a visitor can still reach on the site, with a link to them in Submitted Forms; in a bulk delete one total, in the API's dry run the count. Nothing is taken down by itself, and there is no switch.

## What becomes of the fee order when a record is deleted unpaid? (architect, 2026-12-25, #20374, #20411)
- It goes with the record: a placed unpaid order through the cancel door, an open one through `delete_order()` with a log line naming the record's code and no mail.
- An order paid, partly paid or taken by the payment service stays and is named. A delete of many leaves and counts orders with a started payment.
- The question has the switch "Tell the customer by e-mail", on, drawn only when a mail would go. The record's e-mails that waited for the payment leave the queue.

Related: docs/memory/workflow/decisions-made-product-347.md, docs/memory/workflow/decisions-made-schema-111.md
