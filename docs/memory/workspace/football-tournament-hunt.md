---
name: football-tournament-hunt
description: Bug hunt of a two-day amateur football tournament (2026-12-29, #23189): results typed by two volunteers into one Data table row, the calendar's day by the hour, standings on the site; fixed, clean, limits, not walked
---

## Which story was walked?
- A tournament of 24 teams in six groups on a sandbox: a Fixtures table (36 matches; group, kick-off, pitch, goals) and a Standings table (points and goal difference by formula), two volunteers with phones, and the standings on a site page through the Data widget.

## What was fixed?
- **A result vanished when two people typed.** One volunteer wrote the home goals and another the away goals of the same match; the second was refused, in the grid and in the row drawer, because the row's revision had moved. Now the form and the grid post what the cell held when it was opened (`cell_was[ID]`, `was`), and `ws_wtable_grid_row_save()` lays only the changed cells over the row as it is now.
- The same cell written by both is still refused: "Somebody wrote 4 here meanwhile. Save again to put yours in its place." stands under it, the typed value stays, and a second save writes it (`workflow-tables-grid-drawer.md`).
- **A calendar day was not in the order of the hours.** The Calendar view showed three matches of a day and "15 more" in the order the rows were typed: 9:30 above 9:00, the day's first matches hidden. Now a day stands by the hour, unless the person sorted the table (`workflow-table-calendar.md`).

## What was tried and is clean?
- A 0 and a negative number are drawn on the site and written in the CSV download; a match not played yet is empty in both.
- Points sort by size (10 before 6), in the panel and on the site.
- The kick-off hour is shown as stored, never shifted.
- Two quick presses of Add in the new-row drawer make one row.
- A visitor's cached page is at most as old as the widget's page cache time (2 minutes at first), by design (`data-view-widget.md`).

## Which limits did the story meet?
- A formula reads an empty number as 0, so a match not played counts as 0-0: the table needs a "Played" tick the formula multiplies by.
- Rollups are worked out on read and take no part in a formula, a sort or the site's widget: standings that add themselves up from the fixtures cannot be shown on the site; the totals are typed.
- One sort column: points, then difference, then goals need one formula, such as `P*10000 + GD*100 + GF`.
- There is no copy of a Data table without its rows, and no calendar file of a table's dates.
- A board card moved on a stale row is still refused; the board reads again and the move is made once more.

## What was not walked?
- The captain's entry form with its consent file and payment, the waiting list, the last place, the notice of a moved day, refunds, the ERP and the vote: only their memory was read. Earlier hunts hold them: `sports-club-season-hunt.md`, `city-run-hunt.md`, `two-buyers-same-moment-hunt.md`, `event-changed-after-sale-hunt.md`, `likes-contest-hunt.md`, `form-left-open-hunt.md`.
- The table's MCP and API writes keep the plain revision rule.
