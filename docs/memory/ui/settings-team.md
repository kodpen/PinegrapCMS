---
name: settings-team
description: Site Settings › Team and working hours as folded rows: the rows' order, names, each row's line of state and pill (team_fold.php)
---

## How is the pane drawn?
- As folded rows through `pg_settings_fold()` (`ui/settings-fold-rows.md`): Departments, Team members, Working week, Working calendar (`ws_team_fold_order()`, `includes/workspace/team_fold.php`). Each card sits whole inside its row with its id (`pgset-ws-departments`, `pgset-ws-people`, `pgset-ws-defaults`, `pgset-ws-calendar`), fields, drawers and the save unchanged.
- The card `pgset-ws-defaults` is the row "Working week"; its heading "Defaults" stays in the card as a search word.
- No Working calendar row while `ws_workdays_ready()` is false.

## What does each row say closed?
- Departments: "5 departments · 1 in the archive", "1 department", "No department yet" (with " · N in the archive" when only archived ones are left).
- Team members: "14 in the team", then " · 2 taken out of it" when anybody is; counted from `ws_settings_candidates()`.
- Working week: "8 hours a day · Monday to Friday" from `WS_DAY_MINUTES` and `ws_workweek()`. `ws_team_fold_days_text()` spans three or more days side by side ("Monday to Thursday"), names fewer one by one ("Saturday, Sunday"), says "Every day" for seven; no day reads as Monday to Friday.
- Working calendar: "11 days off this year · 1 calendar address read", "No day off entered". Days off are the dates of `ws_holiday_year()` for this year, counted once a date; an address is read when synced with no error.
- Pills: only the Working calendar has one, "Cannot be read" (amber, attention, so that row opens first) while a calendar address keeps a reading error.

## Where is it tested?
- `tests/settings_team_fold_test.php`: the lines, the facts, the days text and the pane drawn through the fold with its card ids.

Related: docs/memory/ui/settings-fold-rows.md, docs/memory/workspace/workspace-settings-row-names.md
