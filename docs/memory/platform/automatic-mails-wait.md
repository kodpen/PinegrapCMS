---
name: automatic-mails-wait
description: Automatic e-mails (Order Shipped, bookings, forms) that wait because "Enable Email Campaign Job" is off or its job does not run: what the switch asks, the System Status line and the bell say
module: automatic_mail_wait
---

## Who says that automatic e-mails wait for the campaign job?
- An automatic e-mail is a campaign with `status = 'ready'` that only `email_campaign_job.php` sends. With the job off nothing said so: the script ends before it records a run, and the stopped-job checks pass over a job its own setting stops (`pg_cron_inactive_jobs()`).
- Three places say it now: the switch on E-mail sending › Campaign mail, a System Status line, and one bell for the managers (#19627).
- An update switches nothing on. A running site starts to send only when a person switches the job on; a new site starts with it on ([[new-site-campaign-job]]).

## What happens when a person switches the job on?
- Before the save the card says how many automatic e-mails wait and from when the oldest is. Those over 24 hours late (`PG_CAMPAIGN_LATE_SECONDS`) are paused at the save, unless "send them too" is ticked. They stay listed under Communication › Sends (Campaigns lists only bulk ones); Status "Scheduled" sends one.
- The save also puts `email_campaign_job` into the general job's list (`job_dispatch`). A second run by the site's own cron line is harmless: the job locks its recipients.
- Only this switch pauses them. After an outage a mail made for one person goes however late ([[campaign-hold-late]]).
- The late ones are paused before the job enters the list, so the general job cannot start on them in between.
- A bulk campaign keeps its own question.
- The Site API has no setting that writes the job, so there is no second way to switch it on.

## When does the bell ring and when does it go?
- `pg_automatic_mail_bell_run()` is a part of `job.php`. With the job off it rings at the first tick that finds waiting mails; with the job on but not run for a day (`stalled`) after the state has stood an hour.
- One line a state, for the managers, with the count kept up to date. A line a manager deleted does not come back while the state stands.
- It goes when the job runs, when the switch is saved, or when nothing waits.
- It is a `campaign_held` row whose `order_total` starts with `auto:` (state, count, oldest). The `config_text` row `automatic_mail_bell` remembers the state, since when, and whether it rang.
- A site whose `job.php` does not run gets no bell; the System Status line says it there.

## What does System Status say?
- "Automatic E-mails" stands while a profile of automatic e-mails is on and the job is off or has not run for a day. It names the kinds and links the setting. It is reported, not scored.

Times are the site's own local time, as `email_campaigns.start_time` is. Test: `tests/automatic_mail_wait_test.php`.
