---
name: workspace-my-calendar-phone
description: My calendar below 576 px (CM2): the month's chosen day listed under the grid, the week one day at a time stepped by the arrows and a swipe, icon views, the range's name on its own line of the bar
---

## What does the month show on a phone?
- The grid keeps its coloured bars. Under it stands one day's list (`.ws-mycal-picked`): its heading with the "Today" pill, then the List view's `.pg-list-row` lines (`daySection()`, shared with List), tasks over several days included on every day they cover.
- The day is today at first (the month's first day when today is in another month). A tap or Enter on a day chooses it: the cell is ringed (`.ws-cal-chosen`, `aria-pressed`) and the list redrawn. From 576 px a day still opens the List view from that day.
- A day with nothing: its heading and "Nothing on your calendar this day."

## What does the week show on a phone?
- One day with the hour grid (`workspace_my_calendar_week.js` drawn with that day alone; the column count is `--ws-mycal-days`). Its chips are whole (`.ws-mycal-one-day`), not the month's bars. The bar's title is that day with its whole month and year (`ws_my_calendar_day_title()`).
- The day is the one stepped to, else today, else the week's first (`ui/list-period-week.md`). The bar's arrows and a sideways swipe on the card (over 50 px and mostly sideways) step one day; past the week's last or before its first the next or previous week is read. "Today" returns to today.

## What changed in the bar?
- The views Month, Week, List are icon segments (`.pg-seg-icons`, icons `bi-calendar3`, `bi-calendar-week`, `bi-list-ul`), never the narrow bar's select on this screen; below 576 px the chosen one keeps its word. On touch, in a bar of 400 px and less, it shows its icon alone too (the word stays for screen readers and as the tooltip): with 44 px segments the word would send the views to a second row at 375 px (#20077).
- The range's name reads whole on a phone too ("September 2026", "28 December 2026 – 3 January 2027"), on a line of its own under the buttons (`workspace-calendars-rounder-look.md`).
- The bar's one line (`ui/workspace-screen-bar.md`) did not hold six parts at 390 px: on a phone New plan is the round filled icon button at the bar's start (RL13, `workspace-calendars-rounder-look.md`; shown only while plans can be made) and the Work Calendar button is hidden; the Work Calendar stays in the Workspace menu's Tools.
- Width changes (a turned phone) redraw through `matchMedia('(max-width: 575.98px)')`.

Related: docs/memory/workspace/workspace-my-calendar-week.md, docs/memory/workspace/workspace-my-calendar.md
