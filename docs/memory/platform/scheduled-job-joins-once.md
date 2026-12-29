---
name: scheduled-job-joins-once
description: One rule for a feature that brings its scheduled job (pg_cron_job_join()): only the save that switches the feature on adds it, so a job switched off under Scheduled jobs stays off
module: cron
---

## When does a feature put its job in the general job's list?
- Only when the feature is switched on. Every such switch goes through `pg_cron_job_join($job, $was_on)` (`includes/fn/cron.php`), which writes `config.job_dispatch`; with the feature on before the save it leaves the list alone. A site whose general job does not run the jobs keeps its own schedule.
- The callers say what "on before" means: İYS, its account enabled; Google Analytics and Search Console, a property was linked (another property is no switch-on); a product feed, a tracking carrier service and the Accounting module, their caller asks only for one switched on by the save; the Workspace, its switch under Features or a design template that needs it (`workspace-job-joins.md`).
- The refund reminder of returns has no switch: it joins with a return whose refund falls due while the job has never run (`pg_cron_job_ran()`, a row in `cron_runs`).
- The e-mail campaign job is its own switch (`pg_search_audits_switch()`), as the search and accessibility engines are.

## What went wrong before?
- A save of İYS, another Google property, Search Console linked again and every return sent back brought a switched-off job back.
- Each function added its job to the list as it stood when the request began: one save that switched a product feed and a carrier service on kept only the second job. The list is read as it is now.

## Do the Site API and the assistant switch these on?
- No: neither writes `job_dispatch` nor the features' switches (`pg_settings_field_catalogue()` holds none of them) (2026-12-28).
