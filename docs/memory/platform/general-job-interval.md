---
name: general-job-interval
description: How often the general job (job.php) really comes: measured from its kept last runs, said on the Scheduled jobs card; no step of it may wait for a fixed minute of the clock
module: cron
---

## May a step of the general job wait for a fixed minute of the clock?
- No. A host may start `job.php` every 5 or 15 minutes and on offset minutes (`1-59/5`, `7-59/15`), and a command-line run waits up to 40 s before it loads (`cron-start-wait.md`), so a given minute may never come. A step that runs less often than every tick keeps the time of its last run.
