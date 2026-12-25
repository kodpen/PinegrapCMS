---
name: campaign-hold-late
description: A bulk e-mail or SMS campaign more than 24 hours late is held (paused, bell, Send now / Cancel); a message set to go before a calendar event is closed once the event has begun
module: campaign_hold
---

## When is a bulk campaign held instead of sent?
- Its start time is more than 24 hours ago (`PG_CAMPAIGN_LATE_SECONDS`, a constant): `pg_campaign_too_late()`, asked by `email_campaign_job.php` before either sending flow picks recipients.
- Owner (2026-12-22): "if more than 24 hours have passed, it waits". Nobody expects an old offer days later.
- One already begun is held only when the job stood still: its last finished run (`pg_cron_health_last_runs()`) is older than `stale_after` in `pg_cron_jobs()` (6 hours). At 25 recipients a run a long list takes over a day, and it must run on.
- Without a start time (`1000-01-01`) nothing is late.
- Only `type = 'manual'`. Mails made for one person (abandoned cart, after an order, flows) go however late. Except [[automatic-mails-wait]].
- Maintenance mode stamps no run, so over 24 hours of it holds the campaign on the first run after it.

## What does held mean in the table?
- `status = 'paused'`, no new value or column. The start time stays: a paused bulk campaign with an old start time and recipients waiting is the question the screen asks (`pg_email_campaign_held()`).
- One Site Log line and one bell a campaign (`campaign_held`), told by the run that changed the status.
- The bell goes to managers and, when the campaign's maker has the User role, to them too: that role opens only its own campaigns.
- `order_total` of the bell row carries `channel:seconds late:sent:waiting`; the words are made for the reader (`pg_campaign_held_bell_display()`).
- It is a `warning` row, so the drawer draws "Show", and it has no short title: the drawer shows `short` in place of the title, which names the campaign.
- Each run of the campaign job removes the bell lines of e-mail campaigns no longer paused: released, cancelled or deleted from the list or through the API (`pg_email_campaign_held_bells_prune()`).

## How is an SMS campaign held?
- `pg_sms_campaigns_run_due()` calls `pg_sms_campaigns_hold_late()` first; `sms_campaigns.status` becomes `paused`, a value of the VARCHAR column. It is edited, cancelled and deleted like a scheduled one; only `ready` is ever queued, and the calendar shows only `ready`, as for e-mail.
- One whose scheduler may not send it is held before that: `sms-campaign-scheduler-right.md`.
- Edit SMS Campaign shows the same question. Saved with "Send at this Date & Time" and the old time it asks for a new one; "Send now" goes however late.
- A half-sent one needs no hold: it is queued whole and unsent messages expire after 6 hours. No bulk WhatsApp campaign exists.

## What do the two buttons do?
- Edit Campaign shows "Send now" and "Cancel" (`pg_campaign_held_card()`, posted as `held_answer`). Send now sets the start time to now, or the next run would hold it again; Cancel sets `cancelled`. Both remove the bell line.
- Saving the form with the status changed to Scheduled does the same as Send now when the start time is over a day old (`pg_email_campaign_released_start()`), on the screen and in `PATCH /campaigns/{id}`.

## When is a message about an event not sent?
- `pg_campaign_event_begun()`: its time was before the start of the reserved occurrence and that has begun. The campaign becomes `complete` without a send, with one Site Log line naming the event and the profile.
- A message set for the start or after it goes however late. Each occurrence of a repeating event is judged by its own start.
- A profile counted from the reservation (`schedule_base = 'action'`) goes too: its text does not say the event is ahead.
- The profiles that follow it are still created; `campaign.sent` is not announced, because its payload cannot say that nothing went.
- The Send Campaign window asks the same (`pg_email_campaign_close_begun()`).
- A booking's reminder: `commerce/booking-messages-taken-back.md`.

Related: docs/memory/core/email-campaign-scheduler-right.md, docs/memory/platform/maintenance-mode-jobs-wait.md, docs/memory/platform/outage-catch-up-hunt.md
