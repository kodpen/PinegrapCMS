---
name: workspace-api-catch-up
description: Plan (owner 2026-12-07): what the Workspace gained since mid-November and the external API and MCP do not reach yet; four chains of steps (board, Flows, the rest, direct messages)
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
A chain runs in order (its steps share files); the four chains run side by side.
- GB1 (M, `free`) Board read in today's shape.
- GB2 (M, after GB1) A task's checklist item by item.
- GB3 (M, after GB2) Task and board events, stale signals.
- GB4 (M, after GB3) Task list filters and paging; a task opened with its column, labels and fields.
- GB5 (M, after GB4) Cover, a task's files, Duplicate.
- GB6 (S, after GB5) Timer, note edit, approvals of a task, a repeating task's move.
- GB7 (M, after GB6) The Trello import as two routes.
- GF1 (M, `free`) Flow catalogue: setting shapes, fixes, route texts.
- GF2 (M, after GF1) Flow choice lists.
- GF3 (M, after GF2) An assistant job read.
- GF4 (M, after GF3) Supervising flows: last and next run, runs across flows.
- GF5 (S, after GF4) Flow events.
- GF6 (M, after GF5) A draft laid out and patched.
- GF7 (M, after GF6) Saved templates; the person's run and job actions.
- GF8 (S, after GF7) A flow's web start address.
- GO1 (M, `free`) Mail conversations: priority, reminders, away.
- GO2 (S, after GO1) A channel table with its card; column order; the agent channel switch.
- GO3 (M, after GO2) Office files read as cells and paragraphs.
- GO4 (M, after GO3) Office files changed and made.
- GO5 (M, after GO4) Canvas: groups, scenes, `.pptx`.
- GO6 (S, after GO5) Read all, notification counts, my highlights, meeting link, preview removal.
- GO7 (S, after GO6) Notes: copy to mine, as Word.
- GO8 (M, after GO7) Mail: send later, block a sender, own signature.
- GO9 (M, after GO8) Canvas: a design file opened, ready content.
- GO10 (M, after GO9) Canvas animation: keys and group motion.
- GO11 (M, after GO10) Canvas animation: Follow, Attach to, sound.
- GD1 (M, `free`) Direct messages read by their two people.
- GD2 (M, after GD1) Direct messages written; sync and inbox.
- Detail: `workspace-api-catch-up-board.md`, `-flows.md`, `-rest.md`, `-direct.md`.

## What is not in this plan?
- Calls: starting, joining and signalling are the browser's WebRTC; the call's state is read already.
- Owner (2026-12-07, agent channel message 979): "direkt mesajları gibi planda olmayanları da ekleyelim sorun yok"; what the first cut left out became GB7, GF8, GO8 to GO11, GD1 and GD2 (`workflow/decisions-made-workspace-64.md`).

## Close-out
- The architect corrects `api/channel-api-differences.md` and the areas' memory, tells the owner, deletes the plan files.

Related: docs/memory/plans/workspace-api-catch-up-board.md, docs/memory/plans/workspace-api-catch-up-flows.md, docs/memory/plans/workspace-api-catch-up-rest.md, docs/memory/plans/workspace-api-catch-up-direct.md, docs/memory/api/channel-api-differences.md
