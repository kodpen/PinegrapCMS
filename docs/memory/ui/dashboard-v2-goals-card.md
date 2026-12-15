---
name: dashboard-v2-goals-card
description: New dashboard My goals card: twelve goals, what a goal counts, its spans day to year, the ring by the card's own width, two rows and "+{n} more" in a drawer, moving goals by grip and arrow keys
---

## What may a goal count?
- At most twelve goals (`PG_DASHBOARD_V2_MAX_GOALS`; three before DG1), kept in the order the card sends: name (60 characters), metric, whole target, span.
- Metrics are the sign-in chip counts that make sense as goals (`pg_dashboard_v2_chip_count()`: visits, forms, comments, subscribers, files, tasks_done, orders) and `revenue` (complete and exported orders, minor units turned into whole ones; gate `shop_summary`).
- `files` (goal and sign-in chip) counts only the files the person's Files card and file list show (`pg_dashboard_files_where()`: no archived folders, design files only for roles 0-1, a User only their granted folders, 0 with none) through `pg_dashboard_v2_files_count_sql()`; it counted every file on the site, so a User's chip named uploads in folders they cannot open.
- The tone compares the share reached with the share of the span gone by: ahead (good), behind (warn), reached (good). A goal on a metric the person can no longer count stays stored but is not drawn; the next goal save drops it.

## Over which span does a goal run?
- `pg_dashboard_v2_goal_spans()`: `day` (today 00:00), `week` (Monday 00:00), `month`, `quarter` (January, April, July, October) or `year`, each to the next one's start in the site's time (`pg_dashboard_v2_goal_span()`); any other stored span is a month.
- The goal form picks it on a segmented control (Today, This week, This month, This quarter, This year), This month pressed first. Under a day left the note counts hours, else days.

## How does the card fit its width?
- The ring follows the card's own width (container `pgdashgoals` on the card body), not the window's: 44 px under 34rem (an S card, a phone), 64 px from 34rem (an M card), 96 px from 62rem (an L card from three columns); the rings wrap in a grid of `auto-fill` columns.
- `pg_dash_cards_personal.js` reads the grid's column count (a `ResizeObserver` keeps it current) and shows two rows; past that the last place is a dashed "+{n} more" button that opens every goal as a list in a drawer (`dialog.drawer` from the side; a sheet from the bottom under 576 px). The drawer is outside `.pg-dash`, so `.pg-dash-goals-drawer` takes the palette too; closing it draws the card again.

## How are goals moved?
- By the grip (shown on hover, focus or touch, in the corner opposite Remove) or the arrow keys on it, Left/Up earlier, Right/Down later, read out as "Position {position} of {total}"; on the card only among the shown rings, in the drawer among all.
- Each move saves the whole list; saves run one at a time, and a refused one puts back the list before it. The card edits the drawn goals only: a goal on a metric the person can no longer count leaves with the first save, as any goal save drops it.

Related: docs/memory/ui/dashboard-v2-personal-cards.md, docs/memory/plans/dashboard-goals.md
