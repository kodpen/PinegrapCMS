---
name: bug-hunt-areas-sends-calendar
description: Bug hunt of Communication › Sends › Calendar (area 84, 2026-12-04): no fault found, what was read clean and why the pointers given were not faults
---

## What was the area?
- `includes/fn/messages_calendar.php`, the calendar branch of `messages_sends.php` (`?view=calendar`) and `tests/messages_calendar_test.php`; given by coordinator Beta (2026-12-04).

## What did it fix?
- Nothing: no fault was found, no `bug` issue opened. The PR holds only this file.

## Why were the pointers not faults?
- `reset($rules)` and `unset($live[$flow_id])` in `pg_messages_calendar_flows()`: a flow has one anchor (`ws_flow_anchor()` reads the first row of `flow_id`), and both a hidden anchor (`ws_flow_anchor_sync()`) and a converted one (`ws_scheduled_convert_rules()`) keep a one-rule list, so no later anchor or rule is lost.
- `email_campaigns.start_time` is a local `DATETIME` written by the panel; the BETWEEN on PHP-zone strings matches how `email_campaign_job.php` and the Sends list read it. A ready campaign without a start time is sent at the next job run, so it never waits on a day.
- Role 3: own campaigns only (`created_user_id`, `created_by`), as `edit_email_campaign.php`, `edit_sms_campaign.php` and the Sends list grant; no screen grants a campaign by contact group.
- `max($from, $now - 3600)` is the screen's rule ("nothing older than an hour ago"); `next_run($from - 1)` gives the first run at or after the period start, so the next week's runs are right.
- "N more" and the day number: `str_replace('cal=month', 'cal=week', …)` on `messages_sends.php?view=calendar&cal=month&date=…` opens that day's week (any `cal` but month is the week).
- The clash key is the PHP-zone hour, the same zone the chips, buckets and day cells are drawn in.

## What else was read clean?
- Filters (a date that does not exist, an array), the days of a week and a month (Monday first, noon anchors over a clock change), the bounds, the previous/next steps (31 January to February).
- Buckets: hours in time order then title, a send outside the days dropped; month cells list four and "N more".
- Sources: SMS only while `pg_sms_campaigns_ready()`; flows only live, sending, time-started and active with a next run, capped at 100; Send later mails in channels the person reads, none for a non-member.
- Chip links open existing screens (`edit_email_campaign.php?id=`, `edit_sms_campaign.php?id=`, `workspace_flows.php?flow=`, `messages_mail.php?conversation=`); the module writes nothing.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/ui/messages-area-sends-calendar.md
