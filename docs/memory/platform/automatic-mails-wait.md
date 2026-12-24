---
name: automatic-mails-wait
description: Automatic e-mails (Order Shipped, bookings, forms) that wait because "Enable Email Campaign Job" is off or its job does not run: what the switch asks, the System Status line and the bell say
---

## Who says that automatic e-mails wait for the campaign job?
- An automatic e-mail is a campaign with `status = 'ready'` that only `email_campaign_job.php` sends. With the job off nothing said so: the script ends before it records a run, and the stopped-job checks pass over a job its own setting stops (`pg_cron_inactive_jobs()`).
- Three places say it now: the switch on E-mail sending › Campaign mail, a System Status line, and one bell for the managers (#19627).
- An update switches nothing on. A running site starts to send only when a person switches the job on; a new site starts with it on ([[new-site-campaign-job]]).

## What happens when a person switches the job on?
- Before the save the card says how many automatic e-mails wait and from when the oldest is. Those over 24 hours late (`PG_CAMPAIGN_LATE_SECONDS`) are paused at the save, unless "send them too" is ticked. They stay listed under Campaigns.
- The save also puts `email_campaign_job` into the general job's list (`job_dispatch`). A second run by the site's own cron line is harmless: the job locks its recipients.
- Only this switch pauses them. After an outage a mail made for one person goes however late ([[campaign-hold-late]]).
- A bulk campaign keeps its own question.
