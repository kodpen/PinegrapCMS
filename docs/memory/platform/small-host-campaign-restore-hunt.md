---
name: small-host-campaign-restore-hunt
description: Bug hunt of two long jobs on small shared hosting: a campaign to 3,000 contacts from the Send Campaign window, and a restore of the shop's own backup on the same and on a new host
module: email_campaign_send, backup_restore
---

## What was walked, and on what host?
- PHP 8.1 under FPM: 128 MB and 30 seconds fixed by the host, some functions disabled, a web server that cuts long requests, an hourly cron.
- A campaign to 3,000 contacts from the Send Campaign window: closed halfway, opened by a second person, taken over by the job, a mail server that refuses, hangs or is slow, an unsubscribe meanwhile.
- A 400 MB backup (504 tables, 3,208 files) restored on the same host and on an empty one: PHP killed while files were copied, tables loaded and tables swapped, and a disk without room.

## What was fixed (#23086)?
- A send request ended by the host in the middle of its batch held its recipients for 15 minutes; it now ends in time (`core/email-campaign-send.md`).
- A mail server that takes nothing cost every recipient an attempt; the window and the job stop and say why (`ui/email-campaign-send-window.md`).
- A finished campaign is announced after its own log line and follow-ups (`core/email-campaign-send-claims.md`).
- A restore cut in the middle left the screen standing (`platform/install-run-cut-request.md`).
- A restore on the same host dropped the mail server and other settings of config.php (`platform/restore-keeps-site-state.md`).
- The "already installed" warning stood over the run; neither Backup Manager nor the drop area said how a backup, or a large one, is put back (`platform/install-run-screen.md`).

## What read clean?
- An uncut restore took 5 s, a cut one 10 to 28 s; a visitor saw the 503 page ("Temporarily unavailable") for one to three seconds.
- Too little disk space is refused with the room needed and free, or, with `disk_free_space` disabled, at the file that did not fit; the site stays as it was and the half copy is removed.
- Continue and Discard of an unfinished restore, on the installation screen and in Backup Manager; the result on a new host without the key.
- An unsubscribe during the sending; two windows at once: nobody was sent to twice.

## What is left?
- #23100: a campaign finished after the backup is sent again once that backup is restored.
- The job sends 25 a run by default, so an hourly cron needs five days for 3,000; the window sends ten a request, a second apart.
- "The server stopped the previous step, so the table it was loading is loaded again" is also shown when it was copying files.
- The restore way still says "The country sets its currency and time zone" without a country field.

## What was not walked?
- An upload through the drop area over the host's limit, a backup from a bucket, SMS campaigns, Redis sessions, Apache.
