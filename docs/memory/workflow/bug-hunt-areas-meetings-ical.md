---
name: bug-hunt-areas-meetings-ical
description: The bug hunt of meetings on the plan (Meeting link, Meeting note, Bring to a channel) and the zone an iCalendar TZID names (ical_zone.php), 2026-12-08: four faults fixed, what read clean
---

## What was hunted?
- `includes/workspace/meetings.php` (the plan item's Meeting link and Join, Make a Jitsi room, the Meeting note, Bring to a channel), its routes `ws_meeting_note` and `ws_meeting_transfer` in `includes/workspace/actions.php`, the meeting notice in `reminders.php`, and their parts of `assets/js/workspace.js`.
- `includes/workspace/ical_zone.php` with `tests/workspace_personal_ical_test.php`; `personal_ical.php` and `personal_plans.php` read only.
- Left out: My meeting link (`workspace_meeting_link.php`, `api_meeting_link.php`), held by an open PR and hunted before (`bug-hunt-areas-meeting-link.md`).

## What was fixed?
- Office 365 calendars name their zone `tzone://Microsoft/Utc`: every timed event of such a calendar showed at the site's time instead of UTC (three hours early on a Europe/Istanbul site). Now read as the name after the prefix (`workspace/workspace-personal-ical-zones.md`).
- Evolution (`/freeassociation.sourceforge.net/Tzfile/Europe/London`) and older Thunderbird (`/mozilla.org/20050126_1/Europe/Berlin`) zone paths were read in the site's zone; now as their IANA tail.
- Older Outlook labels `(GMT+01.00) Amsterdam / Berlin …` and `(GMT) Greenwich Mean Time : …` were read in the site's zone; now at their offset like `(UTC…)` labels.
- Bring to a channel: a decision naming a person with a typed `@username` was shown again as not brought, and brought twice, because the check compared the note's text with the stored message, where the name had become its `<@user:N>` tag. The check now compares the text as `ws_message_send()` stores it. No unit test: the check reads the database; the tag rewrite itself is tested in `tests/workspace_mentions_typed_test.php`.

## What read clean?
- The meeting link check (`ws_meeting_url_clean()`: http(s) only, 500 characters), Join opening in a new tab without the opener, the Jitsi room's random tail (32 letters, no bias), the notice armed again on a changed time and claimed before sending.
- The Meeting note: found by the item's tag (`<#plan:1>` never matches `<#plan:12>`), the reader's own first, only a note the person may read; plan items are readable by every team member (`ws_event_get` has the same rule), so opening one is no leak.
- Bring to a channel: the edit right and the note lock are checked before anything; the limit of 15; rows that became tasks get their tag, and the note is opened again after.

## What was left, and why?
- When tagging the note after the tasks are written fails (the note at its size limit), the tasks stay untagged and a second Bring to a channel writes them again. Not fixed: rare, and the right answer (refuse or warn first) is a behaviour choice.
- Two rows with the same decision in one note are both brought in one go; writing it twice is the note's own text.
