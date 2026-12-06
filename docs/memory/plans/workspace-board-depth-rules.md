---
name: workspace-board-depth-rules
description: Plan workspace-board-depth: the rules every step keeps (one card, status fixed and column free, every place, Flows, API), the decisions that bind it, the owner's answers, what is never built
---

## Which rules does every step keep?
- One card: the task. No new card kind, no board screen of its own, no second task table. A new ability is a property of `ws_tasks` or a table beside it.
- Built once, shown everywhere: a step is not finished while a place of `workspace-board-depth-places.md` that its column names is left out.
- The status stays, the column is free: a task is always in one of the five statuses of `ws_task_statuses()`; a channel's column is tied to one status. The status values are read in about 156 files (Flows, the API, team devices, calendar sync); none of them changes.
- Automation is Flows: no rule table. A column and a label become a start filter, a condition and a field of the boxes (`workspace/workspace-channel-board-rules.md`).
- What the panel does the API does: every write route with `dry_run`, its line in `workspace_flows_parity_table()`, events with `channel_id` (`workspace/README.md`, key rules).
- Data stays where it is: a channel that made no column works as today; no step moves rows in bulk.
- General, never for one trade: column and label names in the drawings are samples.

## Which decisions bind it?
- Owner (2026-11-24): the Board tab holds tasks only, with the views "Board" and "List"; a rule is a flow; a workflow table's board is not touched (`workflow/decisions-made-workspace-51.md`).
- Owner (2026-11-20): no named views of a list's filters (`workflow/decisions-made-product-93.md`). Not offered again here.
- The channel menu holds only the channel's own settings (`workspace/README.md`): columns are managed on the board, labels in the task drawer's picker and the team's settings.
- A new right column is not needed: who may change a channel's settings manages its columns and labels; who may change a task sets them.

## What has the owner answered, and what is still his?
- Owner (2026-12-04, `workflow/decisions-made-workspace-55.md`): team-wide labels and a channel's own labels together. Why: My Tasks and the Planning Board mix channels, and a filter there needs labels all channels share.
- Owner (2026-12-04): the schema of BD1, BD4, BD7 and BD8 (`workspace-board-depth-stages.md`, `-labels.md`, `-card.md`) is approved and built in 2026.11.0. A table or column they do not name is asked anew (CLAUDE.md, Fixed rules 5).
- Owner (2026-12-04): "Done" may hold several columns, "Cancelled" one. The figures and the flows read the status; "n finished earlier" is a column's.
- Owner (2026-12-06, `workflow/decisions-made-workspace-61.md`): "Timeline" is built as drawn, in steps BD11 and BD14.
- Owner (2026-12-06, `workflow/decisions-made-workspace-62.md`): BD10 (own fields) and BD12 (share link) are built in 2026.11.0. Approved with them: table `ws_channel_task_fields`, column `ws_tasks.fields`, the value `board` in `ws_share_links.kind`. BD12 keeps its own security step before the ready label.
- Still his: the column that keeps a board link's "show people's names" switch (agent channel poll 61).

## What is never built here?
- A card shown in two channels: a task has one channel, and "Post the card in" already shows it elsewhere.
- A rule language of the board's own, a market of add-ons, voting, a map view, an inbox screen: Flows, MCP servers and webhooks, polls and the mailboxes' routing cover them.
- A feature of Pinegrap AI's own for "set up a board": with columns and labels in the API and the MCP tools an assistant sets a board up by the same routes.
