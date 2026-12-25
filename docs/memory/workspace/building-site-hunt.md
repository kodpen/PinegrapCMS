---
name: building-site-hunt
description: Bug hunt of a small construction firm's house extension over five months (2026-12-25, #20440), from the request and the quote to the hand-over: four faults fixed, what read clean, what was left
---

## What was walked?
- One job as the firm's owner, the foreman on a phone, the office, an outside trade and the couple who pays: a quote of forty lines changed and signed by its guest link, a job channel shared with two guests, twelve tasks one after the other, a diary of 450 lines, a poll about extra work, a supplier's invoice, the archive. Played on a sandbox at 1,440 and 390 px.

## What was fixed (#20440)?
- A guest read the newest 80 lines only, with no sign that there were more: after some weeks of diary and photos the poll they answered and the plan they were sent were out of reach. "Earlier messages" reads on (`workspace-guest-earlier-lines.md`).
- A guest's message whose answer was lost was posted again at the next press: it carries a `send_key` as the team's writes do (`panel-write-sent-again.md`).
- The ERP had no cubic metre and no tonne: concrete and gravel were priced as pieces, and a supplier's e-invoice in cubic metres printed "MTQ" (`erp/erp-line-unit-shown.md`).
- The same supplier's invoice typed twice was owed twice without a word (`erp/erp-supplier-invoice-number-twice.md`).

## What read clean?
- The quote: forty lines posted whole, changed, a line taken out, signed on a phone; its sum on the page, in the list and in the panel.
- Read in the code only: a photo that fails in the middle of ten goes back to the writing box, the rest go on as one group; a second press of the team's own post makes no second one.
- The search finds a line of the first weeks by two of its words, and one group read alone gives up to 500.
- A moved task takes its start day and its reminder along; the guest's task card shows the new day.
- After the archive the warranty message still waits under Scheduled messages.

## What was left, and why?
- A poll whose time ends after the channel was archived writes its result line there at the next opening: it is the answer to a question asked before, unlike the line of a finished task (`customer-project-story-hunt.md`).
- Read in the code only: a scheduled message of an archived channel is not posted; on its day its writer is told, and the archive does not say so beforehand.
- Not in the product: an option inside a quote, one quote billed in stages, a sum held back, a job's own income and cost, a whole chain of tasks moved at once, a date in the search.

Tests: `tests/workspace_building_site_test.php`, `tests/erp_building_site_test.php`.

Related: docs/memory/workspace/customer-project-story-hunt.md, docs/memory/erp/kitchen-made-to-order-hunt.md, docs/memory/workspace/workspace-guests-shared-hunt.md
