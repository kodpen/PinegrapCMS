---
name: dashboard-v2-goals-card
description: New dashboard My goals card: twelve goals, its spans day to year, the ring by the card's own width, two rows and "+{n} more" in a drawer, moving goals by grip and arrow keys
---

## What may a goal count?
- At most twelve goals (`PG_DASHBOARD_V2_MAX_GOALS`; three before DG1), kept in the order the card sends: name (60 characters), metric, whole target, span and, narrowed, `only`; `told` once the bell told it reached (`dashboard-v2-goal-drawer.md`).
- The metrics, their gates, the queries and "Only for": `dashboard-v2-goal-metrics.md`.
- The tone compares the share reached with the share of the span gone by: ahead (good), behind (warn), reached (good). A goal on a metric the person can no longer count stays stored but is not drawn; the next goal save drops it.

## Over which span does a goal run?
- `pg_dashboard_v2_goal_spans()`: `day` (today 00:00), `week` (Monday 00:00), `month`, `quarter` (January, April, July, October) or `year`, each to the next one's start in the site's time (`pg_dashboard_v2_goal_span()`); any other stored span is a month.
- The goal form picks it on a segmented control (Today, This week, This month, This quarter, This year), This month pressed first. Under a day left the note counts hours, else days.

## How does the card fit its width?
- The ring follows the card's own width (container `pgdashgoals` on the card body), not the window's: 44 px under 34rem (an S card, a phone), 64 px from 34rem (an M card), 96 px from 62rem (an L card from three columns); the rings wrap in a grid of `auto-fill` columns.
- `pg_dash_cards_personal.js` reads the grid's column count (a `ResizeObserver` keeps it current) and shows two rows; past that the last place is a dashed "+{n} more" button that opens every goal as a list in a drawer (`dialog.drawer` from the side; a sheet from the bottom under 576 px). The drawer is outside `.pg-dash`, so `.pg-dash-goals-drawer` takes the palette too; closing it draws the card again.

## What does a ring open?
- The goal's drawer: figures, the last six spans, Edit and Delete; and the bell line when a goal is reached: `dashboard-v2-goal-drawer.md`.

## How are goals moved?
- By the grip (shown on hover, focus or touch, in the corner opposite Remove) or the arrow keys on it, Left/Up earlier, Right/Down later, read out as "Position {position} of {total}"; on the card only among the shown rings, in the drawer among all.
- Remove takes the goal out of the list's numbering at once (`goalLeaves()`, `pgDash.goalsRenumbered()`, `tests/dashboard_goals_js_test.php`), so a second Remove or a move before the save answers takes the right goal; a refused Remove draws the card again.
- Each move saves the whole list; saves run one at a time, and a refused one puts back the list before it. The card edits the drawn goals only: a goal on a metric the person can no longer count leaves with the first save, as any goal save drops it.

Related: docs/memory/ui/dashboard-v2-goal-drawer.md, docs/memory/ui/dashboard-v2-goal-metrics.md, docs/memory/ui/dashboard-v2-personal-cards.md, docs/memory/plans/dashboard-goals.md
