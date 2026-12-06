---
name: workspace-board-design-rules
description: The rules every new channel Board part keeps (one card, status fixed and column free, built once and shown everywhere, Flows not rule tables, API parity) and what is never built on the board
---

## Which rules does a new board part keep?
- One card: the task. No new card kind, no board screen of its own, no second task table. A new ability is a property of `ws_tasks` or a table beside it.
- Built once, shown everywhere: a part is not finished while a place of `workspace-board-places.md` that should show it is left out; its PR names each place and what it shows there, or why nothing.
- The status stays, the column is free: a task is always in one of the five statuses of `ws_task_statuses()`, and a channel's column is tied to one status. The status values are read in about 156 files (Flows, the API, team devices, calendar sync); none of them changes.
- Automation is Flows: no rule table. A column, a label or a field becomes a start filter, a condition or a box field (`workspace-channel-board-rules.md`).
- What the panel does the API does: every write route with `dry_run`, its line in `workspace_flows_parity_table()`, events with `channel_id` (`README.md`, key rules).
- Data stays where it is: a channel that made no column, label or field works as before; no step moves rows in bulk.
- General, never for one trade: column and label names in drawings and samples are examples.

## Who manages what?
- No right column of its own: who may change a channel's settings manages its columns, labels and task fields; who manages the team's settings manages the team's labels; who may change a task sets its column, labels, cover and field values.
- The channel menu holds only the channel's own settings: columns are managed on the board, labels in the task drawer's picker and Team settings, fields in the "Task fields" window.

## Which owner answers stand?
- Owner (2026-11-24): the Board tab holds tasks only, with "Board" and "List" (now also "Timeline"); a rule is a flow; a workflow table's board is not touched (`workflow/decisions-made-workspace-51.md`).
- Owner (2026-11-20): no named or saved views of a list's filters, labels included (`workflow/decisions-made-product-93.md`).
- Owner (2026-12-04): "Done" may hold several columns, "Cancelled" one; the figures and the flows read the status, "n finished earlier" is a column's (`workflow/decisions-made-workspace-55.md`).
- Owner (2026-12-04): an archived Trello card is left out on import, or made "Cancelled" by a switch of the preview that starts off.

## What is never built on the board?
- A card shown in two channels: a task has one channel, and "Post the card in" already shows it elsewhere.
- A rule language of the board's own, a market of add-ons, voting, a map view, an inbox screen: Flows, MCP servers and webhooks, polls and the mailboxes' routing cover them.
- A Pinegrap AI feature of its own for "set up a board": with columns, labels and fields in the API and MCP tools an assistant sets a board up by the same routes.
- Labels on messages, notes or workflow table rows: a table has its own List and Status columns.

## What stays apart?
- A workflow table's board (`workflow-table-board.md`) shares the board component; the column menu may come to it only as a plan of its own.
- The team-device app lives outside this repository (`mobile-api-shelved.md`): old clients keep working because the status values stay.
