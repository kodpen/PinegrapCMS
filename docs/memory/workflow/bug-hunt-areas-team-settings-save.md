---
name: bug-hunt-areas-team-settings-save
description: Bug hunt of the Team and working hours save (2026-12-10, #14840): a calendar address added twice, an unread holiday day; archived department leads left
---

## Which area was hunted?
- `includes/settings/workspace_team.save.php` and its save path: `ws_settings_people_check()` / `_write()`, `ws_settings_department_check()` / `_save()` / `_archive()` (`includes/workspace/team_settings.php`), `ws_settings_defaults_save()`, `ws_holidays_settings_request()` / `_refused()` / `_post()`, `ws_holiday_add()`, `ws_holiday_feed_add()` / `_sync()` (`workdays.php`), the label save and archive (`labels.php`).
- The folded rows were hunted on 2026-12-08 (`bug-hunt-areas-ws-settings-folds.md`).

## What was fixed?
- Add a calendar address took an address already kept for the same people (company, or one department): its days were read twice and a day left out on one row still counted from the other.
- `ws_holiday_feed_known()` finds it (webcal read as https); `ws_holiday_feed_add()` refuses it and the dialog marks the drawer's field before anything is written: "This calendar address is already added." The same address for another department is still its own row. Test: `tests/workspace_holiday_feed_test.php`.
- Add a holiday with a typed day that could not be read (31.02.2026) answered "A holiday needs a name and a first day." though both were given. `ws_holiday_input()` now says "Write the date as day.month.year." on that field. Test: `tests/settings_workspace_calendar_test.php`.

## What read clean?
- Everything is checked before anything is written: team rows, the pressed department, the label, the calendar's add forms; refused defaults stop before the team rows are written. A refusal after the writes (archive, database) is a warning.
- Rank rule on team rows (`ws_settings_may_edit_person()`), nobody taking themselves out, hours 0 to 24 and the default stored as 0; department name unique among active ones (case-insensitive collation), bringing one back checked the same way; CSRF before the module; calendar addresses https only, called through `api_http_request()` (resolved, private ranges refused, no redirects); timed feed events skipped, so no day shifts across time zones.

## What was left, and why?
- Archiving a department keeps its leads' rights: `ws_lead_departments()` and `ws_led_people()` (`access.php`) do not ask `archived`, so a lead still plans for the department and hands its people's work around while the department shows nowhere. Archived departments keep other effects on purpose (a mailbox's readers, `workspace/mail-room.md`), so whether archiving ends lead rights is a question for the architect, named in the PR.
- Unticking Own department on someone's only own department marks it again on save ("first department is theirs"), documented behaviour.
- Remove on a day off that is already gone says nothing; low harm.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workspace/workspace-holiday-settings.md, docs/memory/workspace/workspace-settings-card-saves.md
