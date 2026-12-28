---
name: small-host-campaign-restore-hunt
description: Bug hunt of two long jobs on small shared hosting: a campaign to 3,000 contacts from the Send Campaign window, and a restore of the shop's own backup on the same and on a new host
module: email_campaign_send, backup_restore
---

## What was walked, and on what host?
- PHP 8.1 under FPM: 128 MB and 30 seconds fixed by the host, some functions disabled, a web server that cuts long requests, an hourly cron.
- An e-mail campaign to 3,000 contacts from the Send Campaign window, and a backup with a few hundred MB of files restored on the same host and on an empty one.
