---
name: slow-screens-query-count
description: Plan (2026-12-22): five panel screens the problem reports show at 14 to 18 s on a slow database server; each step counts the screen's queries on a sandbox and cuts them; steps SQ1-SQ5
priority: 6
---

## Why?
- The second reading of the problem reports (22 reports, to 2026-12-21). The five screens below average 14 to 18 s on one installation whose database server answers each query in milliseconds, not microseconds (`platform/database-answers-slowly.md`): there a screen's query count is its time.
- The reports of the first reading did not show them, or with one or two hits (`platform/problem-report-first-reading.md`). No site is named in a step, a PR or memory (`workflow/problem-report-reader-rule.md`).

## What does every step do?
- Measure first, on a sandbox with enough rows: the screen's queries, its CPU and its time, with the Performance Log (`ui/performance-log-screen.md`). A figure is queries and CPU beside the time, never the time alone.
- Then cut what the count shows: a query a row (one query for the page of rows), the same read twice, a count over a whole table where the page needs a page, a part drawn though it is closed (drawn when opened, as `ui/settings-pane-later-parts.md` did).
- What the screen shows, and to whom, stays as it is: no row, column, filter or right changes. No schema change; a missing index is named in the PR and asked of the architect.
- A screen that is light already (under about 60 queries, no query a row) gets no change: the PR writes the figures into memory and says so.
- The PR writes before and after into a memory file of the screen's folder and names here what the report would have had to hold to answer it.

## Which steps are there?
- SQ1 (M) Site Log (`view_log.php`): 8 hits, 7 slow, average 16.6 s, longest 33.9 s in one report. Read `ui/site-log-paging.md` first.
- SQ2 (M) Performance Log (`view_performance_log.php`): average 18.2 s, longest 22.5 s, 3 slow hits in two reports. The screen that measures must open on a slow server.
- SQ3 (M) Workspace notes (`workspace_notes.php`): 9 hits, 7 slow, average 14.0 s, longest 36.6 s. Read `workspace/notes-screen-opening.md` first.
- SQ4 (M) A Data table (`workspace_wtables.php`): average 16.3 s, longest 25.6 s, 4 slow hits in three reports. Read `workspace/workflow-tables-screen.md` first.
- SQ5 (M) Incoming e-mail (`messages_mail.php`): average 18.3 s, longest 29.0 s, 9 slow hits in six reports. First tell the wait for the mail server from the queries; only the queries are this step's.

## What waits for the next reports?
- The dashboard, the Settings panes, the Workspace screen, `session_state.php`, `toolbar.php` and the Site API: their fixes landed on 2026-12-21, and no report yet covers a full day on a build that holds them. The architect reads the next hand-over against the first reading.

## Close-out
- By the architect, after SQ5: a line per screen in `platform/problem-report-first-reading.md` under "Where is each fix written?", this file deleted.
