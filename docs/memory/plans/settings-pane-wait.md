---
name: settings-pane-wait
description: Plan (2026-12-21): Site Settings › Assistants and agents waits many seconds and holds the panel behind it; steps SW1 the session, SW2 the first draw, SW3 cron starts spread
priority: 7
---

## Why?
- Owner (2026-12-21), on a running site, the dashboard opened at `#settings/workspace_assistants`: the screen waits very long, stutters, and the settings cannot be scrolled.
- Measured in his browser the same hour: the page 20.7 s to its first byte; the pane's request 16.9 s; three `api.php` calls beside it 3.0, 9.8 and 16.6 s, each answering as the one before ended. Alone the pane took 6.2 and 8.8 s; its answer is 318 kB.
- That site's Performance Log: `settings_pane.php` 100 hits, average 2.3 s, longest 25.8 s, CPU 0.5 s, 489 queries on average, 1,477 at most. Once drawn the pane scrolled: the wait is the fault.
- PF9b (#17298, `ui/settings-pane-cost.md`) took the status checks out of the Maintenance scan pane and measured every pane at 40-150 ms on a fresh install, with no agent, server or request in it. This pane on a site that holds them is what is left.

## Which steps?
- SW1 (S) The pane lets go of the session.
- SW2 (M) The pane's first draw is made light.
- SW3 (S) Cron-started runs do not start on the same second.

## What does SW1 change?
- `settings_pane.php` keeps the session to the end of its draw, so every other panel request of the same browser waits in `session_start()` behind it (`platform/session-lock-light-requests.md`).
- A GET of a pane closes the session (`session_write_close()`) once the sign-in, the role and the token are read, before the pane is built. First find what the build writes to the session after that point (a token made late, notices read and cleared, kept form values): it moves before the close, or the PR says why not. A POST keeps the session.
- The `api.php` actions the dashboard sends beside a pane and that only read close it too; a slow one that cannot is named in the PR.
- Shown on a sandbox as PF4 did: a slow pane, a light request beside it, before and after; a test like `tests/perf_monitor_session_test.php`.
- No screen changes. About 200 lines. Any time.

## What does SW2 change?
- `includes/settings/workspace_assistants.php` builds, in the first request, the card of all nine folded rows and every drawer (each agent's and server's, the request lists, the guides, "Show all N"), though one row is open and every drawer shut.
- Measure first on a seeded sandbox (8 agents with requests, 5 MCP servers): queries and time of each card and drawer; the figures go into the PR and memory.
- Then, largest first: what is read again for each agent or server is read once; a part that holds no posted field (the request lists, "Use by person", the guides) is fetched when its row or drawer is first opened, with the look's skeleton lines while it comes.
- A part that holds posted fields stays in the first draw, unless a test pins that a Save leaves a part never loaded alone. Names, ids, anchors and the search index stay (`ui/settings-fold-rows.md`).
- Aim: the first draw under 150 queries there; what is left is written with its figure.
- Screen check on the sandbox: every row opened, every drawer, a search hit and an address that land in a folded row, a Save with nothing changed; 1440 and 390 px. After SW1. About 600 lines.

## What does SW3 change?
- Why and the figures: `platform/cron-jobs-start-together.md`.
- `job.php`, `email_campaign_job.php` and `update_search_index.php`, run from the command line, wait before `init.php` is loaded: a number of seconds fixed for the install (from its path, 0 to 40). Not for a run from the browser or by URL, and not with the argument `--now`.
- The wait counts in no time budget (`pg_cron_clock()` starts after it). Test: the pure function that gives the seconds. Memory: `platform/scheduled-job-resume.md`. About 100 lines. Any time.

Related: docs/memory/ui/settings-pane-cost.md, docs/memory/platform/session-lock-light-requests.md, docs/memory/ui/settings-fold-rows.md, docs/memory/workspace/workspace-assistant-settings.md
