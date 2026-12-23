---
name: hourly-consultant-hunt
description: Bug hunt 2026-12-23: hours recorded on Workspace tasks and billed from the ERP (task_time.php): what a billed hour comes to, which hours the draft form reaches, a cancelled invoice
---

## How do hours on tasks become an invoice?
- A channel whose customer is an ERP current account: Summary tab, "Time spent" card, "Create an invoice draft" (`ws_task_time_invoice()`): the billable, unbilled rows between two days, one line a task, one hourly rate for the whole draft. The rows take the draft's id (`ws_task_time.invoice_id`) in the same transaction, so an hour is on one draft only.
- Two rates: two drafts by days, or the unit price changed on the draft's line. A fixed fee and expenses passed on are lines typed on the draft. A retainer with hours carried over is kept by hand: the product has none.
- "1.50" or "1,5" typed as a duration is refused, never read as 1:50; "1.5h" is 90 minutes (`ws_task_time_parse()`).
