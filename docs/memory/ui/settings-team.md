---
name: settings-team
description: Site Settings › Team and working hours as folded rows: the rows' order, names, each row's line of state and pill (team_fold.php)
---

## How is the pane drawn?
- Built in #12323, #12350, #12386 (members: `workspace/workspace-team-settings.md`); the 2026-11-21 scan found its table overflowing a phone.
- As folded rows through `pg_settings_fold()` (`ui/settings-fold-rows.md`): Departments, Team members, Working week, Working calendar (`ws_team_fold_order()`, `includes/workspace/team_fold.php`). Each card sits whole inside its row with its id (`pgset-ws-departments`, `pgset-ws-people`, `pgset-ws-defaults`, `pgset-ws-calendar`), fields, drawers and save unchanged.
- The card `pgset-ws-defaults` is the row "Working week"; its heading "Defaults" stays in the card as a search word.
- No Working calendar row while `ws_workdays_ready()` is false.

## What does each row say closed?
- Departments: "5 departments · 1 in the archive", "1 department", "No department yet" (with " · N in the archive" when only archived ones are left).
- Team members: "14 in the team", then " · 2 taken out of it" when anybody is; counted from `ws_settings_candidates()`.
- Working week: "8 hours a day · Monday to Friday" from `WS_DAY_MINUTES` and `ws_workweek()`. `ws_team_fold_days_text()` spans three or more days side by side ("Monday to Thursday"), names fewer one by one ("Saturday, Sunday"), says "Every day" for seven; no day reads as Monday to Friday.
- Working calendar: "11 days off this year · 1 calendar address read", "No day off entered". Days off are the dates of `ws_holiday_year()` for this year, counted once a date; an address is read when synced with no error.
- Pills: only the Working calendar has one, "Cannot be read" (amber, attention, so that row opens first) while a calendar address keeps a reading error.

## How are Departments, Working week and Working calendar drawn open?
- Departments: one list row each (`ws_settings_department_row_html()`): a tile in the department's colour, the name, the grey pill "In the archive", the line of people, leads and channel, then Edit (only the pencil under 576 px) and the archive button. "New department" quiet with a plus.
- Working week (card `pgset-ws-defaults`): the three fields in one column with look A labels and fields, the day buttons, and "Open the Working calendar" (`data-pg-set-goto`, opens that row; drawn only while `ws_workdays_ready()`).
- Working calendar: one help line, then the groups "Days off" (`ws_holidays_list_rows()`) and "Calendar addresses" (`ws_holiday_feed_row_html()`) as list rows, each with its quiet "Add …" button beside the group label, and "Next days off" between them.
- A calendar address whose reading failed carries the amber pill "Cannot be read" and its error as the line (`ws_team_fold_feed_line()`). Dates: `ws_team_fold_holiday_when()`. The iCal help with the Google example sits in the "Add a calendar address" drawer.
- Team members, Days off and Calendar addresses show five rows, then "Show all N" (`pgset-ws-people-all`, `pgset-ws-holidays-all`, `pgset-ws-feeds-all`), drawn by the pane's one `$ws_list` closure.
- A row's buttons go under its name when both do not fit (`.ws-settings-row` wraps, the name keeps 9rem); a long department name in a pill ends in an ellipsis. Why: at 390 px a calendar address's buttons squeezed its name to a letter a line (#12386).
- `ws_holidays_settings_card()` (old Workspace Settings) had no caller; removed in #12386.

## What must a change keep?
- Names, ids, values, anchors, search words and the save (`workspace/workspace-settings-row-names.md`); one Save; no `required` in a drawer.
- Who is in the team: roles 0-2 unless taken out, a basic user by the Workspace right.

## Where is it tested?
- `tests/settings_team_fold_test.php`: the lines, the facts, the days text, the holiday dates and a calendar address's line, the list rows and cuts, and the pane drawn through the fold with its card ids.

Related: docs/memory/ui/settings-fold-rows.md, docs/memory/workspace/workspace-settings-row-names.md
