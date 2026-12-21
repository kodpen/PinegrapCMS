---
name: cron-jobs-start-together
description: Many sites on one hosting account: their cron jobs start on the same second every five minutes and hit the account's CPU limit; what was read on one account (2026-12-21) and what follows
---

## What was seen?
- One shared hosting account (CloudLinux limits: 2 cores, 2 GB, 200 processes) holding some fifteen Pinegrap sites. Read on 2026-12-21 in the host's resource screens, at the owner's wish.
- 45 cron jobs; 27 of them on `*/5 * * * *` (`job.php` of 15 sites, `email_campaign_job.php` of 11, others), 4 every minute, 11 `update_search_index.php` nightly or weekly.
- The account hit its CPU limit every hour of the day, 3 to 63 times an hour, and its memory limit in some hours. The host kept 129 snapshots of such moments that day: almost all 15 to 40 seconds after a minute that divides by five, each with 17 to 21 cron processes alive.
- CPU on average 30 to 77 % of the two cores, at night too. OPcache is on for web requests; a command-line run compiles the code anew each time.
- In those moments every web request of every site on the account is slowed: a light PHP request took 0.4 to 2 s, the dashboard 12 to 35 s. The Performance Log shows the bursts as many requests of 30 to 58 s in the same minute, with a second or more of CPU each.

## What is the cause?
- The jobs are light one by one. Together they are some thirty PHP starts in one second on two cores, every five minutes, and each start loads the whole application before it finds that nothing is due.

## What follows?
- For the account: the cron lines are given different minutes (`1-59/5`, `2-59/5` and so on), or fewer sites share an account. A site's owner does that in the host's panel; no agent changes a host's settings.
- One cron line a site is enough where its general job dispatches the jobs (the switch "Run the jobs with the general job", `job_dispatch_enabled`, off on a new install): `pg_cron_jobs()` runs campaigns every five minutes and the search index hourly with a full pass a day. The site's own `email_campaign_job.php` and `update_search_index.php` lines are then leftovers: 22 of that account's 45. With the switch off, removing them stops both there.
- For the product (SW3): a run started by cron from the command line waits 0 to 40 seconds fixed for the install's path before it loads the application, so sites sharing an account no longer start together; `--now` skips it. How: `cron-start-wait.md`.
- A host that calls the job by URL (wget, a URL cron) gets no wait: there the cron lines' minutes are the fix.

Related: docs/memory/platform/database-answers-slowly.md, docs/memory/ui/settings-pane-later-parts.md, docs/memory/platform/scheduled-job-resume.md, docs/memory/ui/settings-maintenance-cron.md
