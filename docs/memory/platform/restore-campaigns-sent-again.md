---
name: restore-campaigns-sent-again
description: After a restore the result screen says how many campaigns of the backup were not finished and may be sent again, by themselves or only by a person, with a link to the Sends list
module: restore_campaigns
---

## Why can a campaign go out twice after a restore?
- A backup brings back the campaign's status and each recipient as they were. What was sent between the backup and the restore is recorded nowhere, so a person who got the message since is waiting again. The same is true of automatic campaign e-mails and of SMS campaigns.

## What does the restore say?
- "Some campaigns may be sent again" on the installer's result, a row for each kind with how many and "Open the list", and a warning line in the run's list, which a run cut off for the browser shows too. Before (#23100) a restore over the same site said nothing.
- For every restored backup: own server, another server, another address (there under the warning of `site-copy-warning.md`). Never for a new site, and not when nothing waits.
- Nothing is paused or held: a warning alone, as the owner chose for a copy (`workflow/decisions-made-product-289.md`).

## What is counted?
- `pg_restore_campaigns_counts()` (`includes/fn/restore_campaigns.php`): `email_campaigns` `ready` (scheduled, waiting or half sent) and `paused`, manual and automatic apart. Campaigns, not recipients: a group filled by a rule is read when it is sent.
- SMS: `ready`, `paused`, and `queued` while a message of it still waits in `sms_outbox` unexpired or the mark of a cut run stands; the row names these "Half sent", as the Sends list calls them Completed. Left out when no provider account opens (`pg_sms_ready()`), as nothing is sent then.
- WhatsApp has no campaigns.

## Does a counted campaign go out by itself?
- E-mail: only with the campaign job on; else it waits for "Send Campaign", and the row says that. The switch is read from the written `data/config.php`, not from the constant: the request may still run with the file it replaced.
- With the job on a manual campaign more than a day late is paused instead (`campaign_hold.php`), so the words are "can send", never "will".
- SMS goes with the general job whatever the campaign job says.

## What does the link leave out?
- The Sends list goes back 90 days at most: an older campaign with no send time is counted but not listed there; the Campaigns list has it.

Tests: `tests/restore_campaigns_test.php`.

Related: docs/memory/platform/site-copy-warning.md, docs/memory/platform/restore-keeps-site-state.md, docs/memory/platform/install-run-screen.md
