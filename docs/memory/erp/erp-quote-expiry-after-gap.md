---
name: erp-quote-expiry-after-gap
description: Sales quotes that ran out while the scheduled task stood still are announced once as expired: the days looked back on, the bell row's 'ended', the follow-up's wording and day (#18023)
---

## What happens to a quote whose last day fell while the scheduled task stood still? (#18023)
- The first run of `erp_stock_alert_job.php` after the gap announces it once, in a bell row of its own ("Quotes have expired", link to the Expired quotes), beside the ordinary "Quotes about to expire" row. Before, the query began at today and it was never named.
- `erp_alert_quote_ended_window()` (`includes/erp/alerts.php`): from the day after the job last finished to yesterday, at most `ERP_ALERT_QUOTE_ENDED_DAYS` back. The day of the last run is left out: that run announced it.

## Why does a site without a gap, or the first run after an update, stay quiet?
- A job that finished today or yesterday gives an empty stretch. So does no known finished run.
- The last run is the completion marker `erp_stock_alert_job_done` in `cron_runs` (`pg_cron_last_runs()`), not the plain row, which every tick stamps (platform/scheduled-job-resume.md).
- Quotes older than the stretch stay unannounced (`expiry_notified_at` 0), and that is meant.
- The ended quotes are read without a limit: the next run has a fresh marker and would not look back for the rest.

## How does the bell know which sentence to say?
- By what the row was written with: `order_total` is the days looked ahead, or `ended` (`ERP_ALERT_QUOTE_ENDED`). Never by the time it is read, or an old "about to expire" row would change its words.

## What does the Workspace follow-up say?
- "Sales quote <number> has run out", due today at 23:59 (`erp_alert_quote_ended_followup_input()`): the follow-up code refuses a reminder for a day already past.

## Do the other notices of alerts.php have the same gap?
- No. Low stock and the stock plan compare the state now with a stamp; "Sold at a loss" reads the last 30 days; money in and the refused automatic invoice are written as they happen.

Tests: `tests/erp_quote_ended_test.php`.

Related: docs/memory/erp/erp-alerts.md, docs/memory/erp/erp-quotes.md
