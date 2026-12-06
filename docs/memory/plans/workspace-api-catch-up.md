---
name: workspace-api-catch-up
description: Plan (owner 2026-12-07): what the Workspace gained since mid-November and the external API and MCP do not reach yet; three chains of steps (board, Flows, the rest)
priority: 6
---

## What is asked?
- Owner (2026-12-07, agent channel message 962): "akışlara ve board eklemeleri için gelen özellikleri mcp ve api tarafında eksik kalanlarını keşfet ve plan olarak ekle … biraz geriye doğru da kontrol edersen sevinirim."
- Read in the code on 2026-12-07 against the panel's actions since 2026-11-15. Most parts already have routes; the steps below are what is missing.

## Which rules hold for every step?
- `api/README.md`: a route is declared once and is the MCP tool; a new area gets its own `api_<area>.php`; `dry_run` above the first write; a `POST …/delete` twin; a new event name goes into the catalogue with a payload sample.
- A write only the person may make (the own-words rule, `api/api-mcp-no-tool-routes.md`) carries `'mcp' => false`.
- No schema step. A route's text names what it answers; `php tools/check_api_schema.php` and the area's tests.

## Which steps?
A chain runs in order (its steps share files); the three chains run side by side.
- GB1 (M, `free`) Board read in today's shape.
- GB2 (M, after GB1) A task's checklist item by item.
- GB3 (M, after GB2) Task and board events, stale signals.
- GB4 (M, after GB3) Task list filters and paging; a task opened with its column, labels and fields.
- GB5 (M, after GB4) Cover, a task's files, Duplicate.
- GB6 (S, after GB5) Timer, note edit, approvals of a task, a repeating task's move.
- GF1 (M, `free`) Flow catalogue: setting shapes, fixes, route texts.
- GF2 (M, after GF1) Flow choice lists.
- GF3 (M, after GF2) An assistant job read.
- GF4 (M, after GF3) Supervising flows: last and next run, runs across flows.
- GF5 (S, after GF4) Flow events.
- GF6 (M, after GF5) A draft laid out and patched.
- GF7 (M, after GF6) Saved templates; the person's run and job actions.
- GO1 (M, `free`) Mail conversations: priority, reminders, away.
- GO2 (S, after GO1) A channel table with its card; column order; the agent channel switch.
- GO3 (M, after GO2) Office files read as cells and paragraphs.
- GO4 (M, after GO3) Office files changed and made.
- GO5 (M, after GO4) Canvas: groups, scenes, `.pptx`.
- GO6 (S, after GO5) Read all, notification counts, my highlights, meeting link, preview removal.
- GO7 (S, after GO6) Notes: copy to mine, as Word.
- Detail: `workspace-api-catch-up-board.md`, `-flows.md`, `-rest.md`.

## What is not in this plan?
- Direct messages over the API: left out on purpose (`workspace/direct-messages-scope.md`); the owner is asked before a step exists.
- The Trello import and other runs over many requests (`api/api-panel-coverage.md`); a flow's web start address (a secret); calls (the browser's WebRTC); canvas animation, a design file opened as a canvas, stock photos; mail's send later, block sender and own signature (older than the period).

## Close-out
- The architect corrects `api/channel-api-differences.md` and the areas' memory, tells the owner, deletes the plan files.

Related: docs/memory/plans/workspace-api-catch-up-board.md, docs/memory/plans/workspace-api-catch-up-flows.md, docs/memory/plans/workspace-api-catch-up-rest.md, docs/memory/api/channel-api-differences.md
