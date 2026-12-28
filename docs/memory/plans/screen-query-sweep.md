---
name: screen-query-sweep
description: Plan (owner 2026-12-25, poll 538): a speed sweep over the screens and pages; a census by area first, then one screen a step, queries counted before and after; rules and what is not a step's to decide
priority: 6
---

## Why?
- Owner (2026-12-25, poll 538): "Hız taraması", chosen for a coordinator's line before the release.
- The model is `plans/slow-screens-query-count.md`, whose five screens landed. On a database server that answers in milliseconds a screen's query count is its time (`platform/database-answers-slowly.md`).
- Bug #20810 showed the size: saving a designed express order with 40 lines asked 1,576 queries and 298 after its PR (#20835) (measured by that PR's worker; confirmed 1, 2026-12-25).

## What does the census do?
- One worker an area, no code change: the store's pages a visitor opens (product, listing, search, My Account, checkout), panel commerce lists and editors, panel content and forms, Workspace screens, ERP screens, the designer and Files.
- On a sandbox with enough rows, each screen with 1 and with 40 or more rows: queries, CPU and time from the Performance Log (`ui/performance-log-screen.md`).
- One memory file an area, in the area's folder, with the table and the day; a figure is queries and CPU beside the time, never the time alone.

## What does a step do?
- One screen, one worker, one PR, the worst of the census first: a query a row, the same read twice, a count over a whole table where a page is needed, a part drawn though it is closed.
- What the screen shows, and to whom, stays as it is: the same output and the same stored rows before and after, shown in the PR.
- Under about 60 queries and none a row: no change; the figures go to memory and the PR says so.
- The PR writes before and after into the screen's memory file and says what was not tried.

## What is not a step's to decide?
- A missing index: named in the PR and asked of the architect; it is a schema step and waits its turn on the migration file.
- A new place for `pg_db_keeping()`: asked of the architect first, in the agent channel, until the function has run one release.
- A file an open PR holds: the screen is skipped and named.

## Close-out
- By the architect: the census files stay as topic files, a line per screen cut; this file deleted.

Related: docs/memory/plans/slow-screens-query-count.md, docs/memory/workflow/new-page-speed-check.md
