---
name: new-site-campaign-job
description: A new installation has the e-mail campaign job on and in the general job's list, so campaigns and Order Shipped go out from the first day; an unattended install, a restore, a running site
module: install_campaign_job
---

## Does a new site send campaigns by itself?
- Yes, once `job.php` runs by cron: `data/config.php` gets `EMAIL_CAMPAIGN_JOB` true, and the owed step `scheduled_checks` puts `email_campaign_job` into `job_dispatch` ([[starter-site-defaults]]). Both are needed: the job's own switch and the general job's list.
- Why: "Mark as shipped" has to tell the customer from the first day (`commerce/new-site-shipping-mail.md`), and that e-mail is a campaign. Before, neither was set, so the first newsletter and every Order Shipped e-mail waited for good (#19627, PR #19618).

## Who decides it?
- `pg_install_campaign_job_value($new_site_language, $typed)`: on for a new site, unless the installation posts `email_campaign_job=false`. The job then stays in the list but does nothing; Scheduled jobs notes "Off under E-mail › Campaign mail".
- A restored backup gets only what the form says: it may hold campaigns that have waited for long.
- A running site and an upgrade change nothing. The panel says there what waits ([[automatic-mails-wait]]).
