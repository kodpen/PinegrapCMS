---
name: erp-quote-followup-settle
description: The expiry follow-up task of a sales quote is marked done by the hourly job once the quote is decided, invoiced, opened again or given another date; which tasks it leaves alone
---

## When is a quote's follow-up closed?
- `erp_quote_followups_settle()` (`includes/erp/alerts.php`) runs in each `erp_stock_alert_job.php`, before the notices and also with the quote notice switched off.
- It marks done, as the quote's maker, the open follow-up of a quote that is no longer open or whose `expiry_notified_at` is 0 (`erp_quote_followup_over()`): its date was moved or it was opened again. The bell then announces the new date and opens a follow-up of that day.
- Before, the old task reminded "runs out" on the old day of a quote extended, accepted or invoiced, and was handed back in place of one for the new day.

## Which tasks are left alone?
- One somebody else opened, or whose title is not the job's own (`erp_quote_followup_own()`): written or renamed by a person, it is theirs to close.
- One whose maker is no longer in the Workspace.

Tests: tests/erp_quote_expiry_followup_test.php. Related: docs/memory/erp/erp-alerts.md
