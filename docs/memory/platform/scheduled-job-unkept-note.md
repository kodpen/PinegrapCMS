---
name: scheduled-job-unkept-note
description: Stock Planning and Profitability say that nothing runs the job behind their figures, with a link to its row under Scheduled jobs, instead of promising tomorrow or the next hour
module: maintenance_cron_list
---

## What does a screen say when nothing runs the job it waits for?
- "Nothing is worked out here: …" (job switched off, general job not running, or no server task runs it) and the link Scheduled jobs to that job's row, for roles below 3. `pg_maintenance_cron_unkept_now($job, $role)`; the state comes from `pg_cron_job_standing_now()` (`cron.php`).
- Stock Planning (`erp_stock_plan_job`) says it while no plan was ever made; a plan that stopped later has its own warning. Profitability (`erp_order_profit_job`) says it beside the count of orders not worked out.
- Returns (`return_reminder_job`) says "Nobody is reminded before a refund falls due: …" while a return is shipped or received (#22700).

## Why?
- A site updated from 2026.4.10 usually starts each job from the server ("Run the jobs with the general job" off, the old default). The upgrade adds the two new jobs to the general job's list only where that switch is on, so nothing runs them there. The screens said "come back tomorrow" and "within the hour" for ever (#22700). A new site has the switch on.

## Where next?
- A new screen whose figures only a scheduled job writes calls the same function where it would say "not yet".

Related: docs/memory/ui/settings-maintenance-cron.md, docs/memory/erp/erp-stock-days.md, docs/memory/erp/erp-order-profit-record.md
