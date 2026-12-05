---
name: bug-hunt-areas-personal-ical
description: Bug hunt of the Workspace personal iCal feed (includes/workspace/personal_ical.php, workspace_calendar_feed.php), PR #13576: what it fixed and what read clean
---

## What was hunted?
- `includes/workspace/personal_ical.php` and the Calendar subscription screen's own-calendar card (`workspace_calendar_feed.php`), PR #13576. An earlier hunt's finds: `workspace/workspace-personal-ical-days.md`.

## What was fixed?
- A busy calendar too large for the sealed column kept its oldest past days and dropped today and the coming weeks: `ws_personal_ical_trim()` cut the list sorted from 62 days back. Now the nearest to now are kept (`workspace/workspace-personal-ical.md`).
- Outlook's monthly and yearly rules (`BYMONTHDAY=15`, `BYMONTH=11`) and a meeting on the nth weekday of a month (`BYDAY=2TU`, `-1FR`, `BYDAY=TU;BYSETPOS=2`) gave only their first occurrence, often years ago, so the meeting never showed. Now they repeat.
- A rule with a long COUNT begun more than 500 periods ago (`DAILY;COUNT=1000` from two years back) gave nothing in the window: the walk stopped after 500 periods (`workspace/workspace-personal-ical-days.md`).

## What read clean?
- The address check and the sealed blob; every card action (Add, Hide/Show, Read now, Remove) reaches only the person's own rows; texts escaped with `h()`.
- EXDATE and RECURRENCE-ID matched by moment; a cancelled override drops its occurrence; COUNT counts left-out dates and skips the 31st a month has not.
- Only the reader's own layer reaches the Work Calendar, My calendar and the Today card.

## What is still not read?
- A monthly rule on several weekdays or other days than the start's, a yearly rule on the nth weekday, WKST other than Monday with INTERVAL: the first occurrence only (unchanged).

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workspace/workspace-personal-ical.md
