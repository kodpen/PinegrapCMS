---
name: lift-maintenance-hunt
description: Bug hunt of a firm that looks after sixty lifts (2026-12-29, #23222): the round, a night breakdown, one payer for nine blocks, a new manager; what was fixed, read clean and left
---

## Which way was walked?
- A firm with sixty lifts in blocks of flats, on a sandbox in the browser at 1440 and 390 px: the lifts as a Data table from an Excel file, the monthly visits made by a flow and by repeating tasks, a visit finished on a phone, a breakdown at night, nine invoices paid with one transfer, a block manager who changes, the list of what is due next month, the table on paper, a row deleted.

## What was fixed? (#23222)
- A flow that made more than 20 tasks or mails in a loop was published without a word, and the items after the twentieth failed: publishing now warns, with how many it can make ([[workspace-flows-runner-rounds]]).

## What was found and left to an issue, as open PRs held the files?
- #23243: a flow's text made from a Data table shows the stored code of a choice and money in minor units.
- #23255: a Data table prints only the rows and columns in view.
- #23260: the average under the grid shows ten decimals.

## What read clean?
- The import: 61 of 63 rows, the two wrong ones refused and named; the table at 390 px without a sideways scroll of the page.
- A visit on the phone: In progress, two checklist items with name and time, a note, Mark done.
- The breakdown flow's waits: a task taken told nobody more, one left alone told the second person.
- One receipt over nine invoices: the screen proposed all nine amounts, after saving all nine were paid and the balance was 0.
- The account's contact changed: the new manager opens the invoice and the statement, the old one gets "not found" for both.
- A deleted row asks first and stays 30 days in the table's deleted rows.

## What was left?
- A table's Site access opens all rows or none: an inspector cannot be shown their own lifts only, and a guest's room holds no Data table.
- A monthly repeat on day 29 whose day falls on a holiday at the month's end moves into the next month; no decision was found on it. By a law of one visit a month, pick an earlier day.
- Two reports of one lift make two tasks; nothing joins them.
- A flow cannot write to an address that stands in a table's cell; no urgent kind of notice goes through quiet hours.
- A task has no signature; a custom form's field has one.

## What did the second walk find? (2026-12-29, no fault)
- Photo and the inspector's PDF on a visit at 390 px: "Add", "File", names with accents kept. A task takes a file only when it is in a channel; without one "File" is not offered.
- End of a contract: a repeating invoice with "Until" wrote its last invoice once, stopped and rang the bell; nothing tells some days before.
- Not built: the time from call to arrival. A task keeps when it was made and done, not when it went to "In progress".
- In a container without a UTF-8 locale the browser drops a chosen file with an accented name: set `LC_ALL=C.UTF-8` before calling it a fault.

## What was not walked?
- The guarantee on a part, the red label.
- The van's stock, a quote's approval, a late payer and a price rise: walked in [[cleaning-firm-month-hunt]] and [[service-contract-year-hunt]].
