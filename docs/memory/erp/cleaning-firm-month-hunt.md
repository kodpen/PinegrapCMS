---
name: cleaning-firm-month-hunt
description: Bug hunt of a firm that cleans homes, stairwells and offices, one month long (2026-12-28): the offer, repeating visits, pairs and keys, hours, the van's stock, monthly invoices, a price raise
---

## Which story is walked?
- Sixty customers visited weekly, every second week or on the first Monday of a month by eight cleaners in four pairs: a price asked for with photos and accepted by its link, visits skipped, moved and ended, a cleaner ill, keys and door codes, a checklist with photos, hours, a van's stock, the monthly invoices, a late payer, a raise from February, a one-off job, the leave of December.

## What was fixed?
- Photos of the finished work, put in a visit's note, were tagged on every later copy of the repeating task (`workspace/task-repeat-what-goes-along.md`).
- Deleting one visit stopped the whole repeat and nothing said so. The question before the delete and the API's text now say it, and name "Cancelled" for one visit (`workspace/task-bin-screens.md`).

## What was read or run clean?
- Run on a sandbox: a weekly visit done, cancelled (the next one comes), deleted; monthly invoices of a head office (30 days), its office and a home, a return for a skipped visit, a receipt. The statement, the aging, the profit by account and the channel's customer card gave the same figures.
- Run too: a quote signed through its link and turned into one draft (a second press refused); goods moved from a depot to a van's stock location, used there, ordered from the minimum and received into the default location.
- Read: leave against bookings (`leave_bookings.php`), the late fee with a part return (`late_fee.php`, first half), hours into a draft (`ws_task_time_invoice()`), order rows from Stock Planning (`erp_purchase_order_rows_for_products()`).

## What was left?
- A stand-in, a line or a photo of one visit goes on to every later one: issue #22800, a decision.
- An order started from Minimum stock brings a product to its minimum, where it still counts as low: issue #22807, a decision.
- An order tagged only in a note goes along to the next copy; "Duplicate" shows a note's files in its form, to be taken off there.
- Missing features, no faults: a repeat on "the first Monday", skipping a visit before its copy opens, one invoice for many orders, a percentage raise over all accounts.
- Not walked: the price form with photos on the site, a failing monthly card, the phone view of a door code, shifts of January. Their own hunts read them alone; their seams with this story stay open.

Related: docs/memory/erp/service-contract-year-hunt.md, docs/memory/workspace/plumbing-firm-hunt.md, docs/memory/platform/workspace-recurring-job-hunt.md
