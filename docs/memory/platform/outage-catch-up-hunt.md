---
name: outage-catch-up-hunt
description: Bug hunt over the first runs after the scheduled task stood still for three to five days: what is made up for, sent once, dropped or skipped (#18009)
module: cron
---

## What did it fix?
- Data request reminder: the 7-day one, sent four days late, still said 7 days, and "2 days" for an overdue request; two runs at once both sent it. Now claimed, with the days really left (`pg_privacy_request_reminder_line()`).
- Reviewer reminder of an application round: same, `pg_application_reminder_subject()`.
- Tasks that went overdue more than two days before the first run started no flow, board rule or scheduled action. The event now goes back 30 days (`WS_TASK_OVERDUE_EVENT_LOOKBACK`); people are still told of two days only.
- Flow template Booking reminder said "tomorrow" on the day of the booking or after it. Flows made from it earlier keep their old boxes.
- A membership whose last day fell in the gap got no warning and nobody knew. The Site Log now says how many (`pg_membership_warning_missed_dates()`); no late mail goes out.

## How does late work stay right?
- A text that names a number of days or "tomorrow" is worded from the date at sending, never from the stage or the wait that was planned.
- A look-back limit is for telling people. What starts work somebody set up (events, flows) needs its own, longer limit, or it is lost without a word.

## What read clean?
- Booking and volunteer shift reminders: only starts still ahead, claimed.
- Meeting, plan and task reminders: dropped when late. Digest: one a day, missed days not repeated. A daily scheduled action runs once.
- Subscription renewals, price notices, cart recovery, store credit mails, refund reminders, content review.
- ERP repeats: every missed date once, original dates, at most 12 a run. Marketplace orders: from the last sync over the whole gap.
- Scheduled pages and bundles, calendar sync, search data, accountant's monthly mail, stock plan.
- One light job a tick, most overdue first, two lanes with their locks; System Status shows the scheduled task stopped.

## What was left, and why?
- The bell's line for a data request reads "ends within 0 days" for an overdue one, and its comment names 7 or 2: #18022 (file held by another PR).
- A quote that ran out in the gap is never announced: #18023 (same).
- A campaign set for before a calendar event still goes out once the event has begun. Decided, not built here (`email_campaign_job.php` was held by #17930): at the moment of sending it is closed as if sent, with one Site Log line naming the event and the profile; one set for after the event goes however late; each occurrence of a repeating event counts on its own.
- Open with the owner, behaviour unchanged: an ordinary campaign whose start time is days past still goes out on the first run; unpaid bank transfer orders are cancelled on the first run, before staff could enter payments that came in the gap.
