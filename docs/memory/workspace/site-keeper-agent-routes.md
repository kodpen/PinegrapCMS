---
name: site-keeper-agent-routes
description: The routes of an application agent that is the Site keeper (api_site_keeper_run.php): its duties, the notebook, one single wake; why the common page is not its to write
---

## Which routes has it beside its request's own?
- `GET /workspace/agent-keeper/duties`: each duty's words, its wakes and whether it is paused. Its own key is enough; a paused keeper is given no duty.
- With the token of the job at work: `GET …/notebook`, `POST …/notes`, `POST …/wakes`. The duty is the job's, never one the caller names.
- A run is closed by its request's answer or fail; there is no route of its own for it.
- They are MCP tools for the agent's own key alone (`docs/memory/api/mcp-agent-own-tools.md`).

## Where is a line or a wake judged?
- By the functions the site's own runner calls: `ws_keeper_note_run()`, `ws_site_keeper_wake_run()` (never `ws_site_keeper_wake_set()`, which skips the rule of a wake's note). The route adds the check of every call (`ws_keeper_outside_call()`), a trial that keeps nothing, and the rehearsal: the same call with its last argument false.
- `ws_assist_api_gate()` lets a keeper's job through to these ids; each handler asks for itself.

## Why has it no `common`?
- The page every duty reads takes no line of a run that read words from outside, and an outside agent's run always counts as one. So the route does not take the argument, and each line it writes carries the mark.

## Which file is loaded when?
- The rows are in `api_site_keeper.php`, read with every call of the API; each names its handlers' file (`file`), read with its own call.

Tests: `tests/site_keeper_run_routes_test.php`.

## What was tried?
- A script over HTTP in a sandbox (confirmed 2, 2026-12-28): all four routes, a wake that came due and reached the agent with its note, a record not opened, a password and an opened order's customer in a note and in a wake (refused), a second wake for one matter, a time that is past, rehearsals, after the end, paused, another keeper. What a site's own keeper is told of a tool, `ws_keeper_outside_words()` says as the route.

Related: docs/memory/workspace/site-keeper-outside-agent.md
