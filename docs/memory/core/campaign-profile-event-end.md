---
name: campaign-profile-event-end
description: A campaign profile of a reserved calendar event can count from the event's end (schedule_base calendar_event_end_time): all-day, series, no end, a moved end, and what becomes a flow
module: email_campaign_schedule
---

## Can a profile count from the event's end?
- Yes, "from calendar event end time" on the profile form, `calendar_event_end_time` in the import and the API. Before, "1 day after" a five-day tour went out on its second day, as only the start could be counted from.
- Only "after" goes with it: "before" is refused by the form, the import and the API (`pg_email_campaign_profile_period_problem()`), as "before action" is.

## What is the end of an event?
- `pg_calendar_event_base_time()`: an all-day event ends at 23:59:59 of its last day, a date of a series at its own end, an event stored with no end (or one before its start) as it starts.
- A series whose places are shared is reserved on date 0, so it counts from its first date that takes place, as the start does: a first date removed (a public holiday) moves the waiting campaigns to the next one, Unremove moves them back (`pg_calendar_event_reserved()`).
- A time of day moves the message on to the next such time after the length: an all-day event ending on the 5th, "1 day after, at 10:00", goes on the 7th.

## Can a switch to the end write to somebody twice or years late?
- No. A campaign is made once, at the reservation, and none for a moment already past. A changed profile makes nothing for those who reserved before; a campaign that waits keeps its time.
- When the event is saved with another end, waiting campaigns move with it (`pg_calendar_event_messages_follow()`), also when only the end changed; so do the Wait boxes that count from it.

## Where are the bases listed?
- `pg_email_campaign_profile_schedule_bases()` (`includes/fn/email_campaign_schedule.php`), the one list of the form, the import and the API. At most 40 characters; a new one needs no migration step.
- The column was an ENUM and is VARCHAR(40) since step `upgrade_2026_11_0_campaign_base_text()` ([[decisions-made-schema-96]] has the rule). No earlier step adds a value to it. While the database is behind the files the panel sends everybody to the upgrade; the API answers and refuses the end with 503 (`pg_email_campaign_profile_end_base_ready()`, `varchar(` is a yes).

## What becomes a flow?
- Only length 0, "at the end", with or without a time of day: a Wait until `{{trigger.end_at}}` of `calendar_event.reserved`. "N days after" the start or the end stays a profile, as the Wait box counts back from a date, never on; the report says so.

Related: docs/memory/core/campaign-profile-flow-map.md, docs/memory/commerce/online-talk-hunt.md
