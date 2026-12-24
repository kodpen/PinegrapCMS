---
name: workspace-flows-box-lists
description: Flow boxes that choose from a list (table, contact group, list page, record kind, agent, MCP server, action, flow, channel): why the list is empty, the way out, a chosen value that is gone
---

## What does a box draw while its list is empty?
- No select but one sentence that says why and who ends it, with a link that opens in a new tab for a reader who may go there. Symptom before (#19947): an empty select, and at most "The box … needs the table it reads" on the Problems list.
- `flow_box_lists.php` words every sentence, alone. Lists: `tables`, `tables_edit`, `groups`, `mail_groups` (e-mail to a contact group), `list_pages`, `reads`, `agents`, `mcp`, `targets`, `flows`, `channels`.
- Reasons (`ws_flow_list_reason()`, pure): `off` the Workspace is off; `setup` the database update is missing; `person` the account lacks a right, a group or its own MCP account; `none` there is nothing; `fit` nothing that fits (tables shared to read only or with no column that keeps what is written, groups filled by rules, pages not open to everyone or without an RSS title field, agents allowed in no channel the account writes in, servers with no tool that reads).
- No sentence names a thing the reader may not know of: it says "this account", since a colleague reads it too.

## Where is the same sentence said?
- The box (`listChoice()` in workspace_flow.js, from `steps.lists`, `ws_flow_lists_form()`), the Problems list and publishing (`ws_flow_list_problems()`), each box's own check as it runs (`ws_flow_list_refusal()`), the first notes of a drafted flow (`ws_flow_empty_notes()`, the "Write a post" box's sentence first).
- On the Problems list it takes the place of the sentence that only asks for the choice, never beside it. A box refused whole (Workspace off, a kind a role-3 member's flow may not hold) keeps that refusal alone.
- The canvas asks with the reader's rights, the problems with the owner's. Somebody who builds no flows is given no lists, so nothing is said of a value they cannot see.

## What of a chosen value that is gone?
- It stays chosen until another one is, by its name where the reader knows it (a kind of record, a server that is on, a table they read), else as `#id`, with the sentence that it is gone (`ws_flow_list_gone()`). An empty list keeps it too, above the reason.
- A list cut at its limit (200 tables, 300 groups or actions) says nothing of a value it does not hold; the server asks for that one value (`ws_flow_list_reaches()`).
- An MCP server whose tools all ask first is built over the API and runs: it is named and called neither gone nor missing.
- A table whose owner left the team is not gone: its box waits (`ws_wtable_flow_check()` paused).

## What does a new list cost?
- A case in `ws_flow_box_choice()`, `ws_flow_list_items()`, `ws_flow_list_reason()`, `ws_flow_list_gone()`, its key in `ws_flow_lists_form()`, one `listChoice()` call, `ws_flow_list_refusal()` in the box's check.
- "Start a flow" (another flow to start) and the channel selects take their entries on the canvas, from the flow list and the channels the person reads; the reason goes to the canvas whatever there is, and the flow's own id is handed to `ws_flow_list_problems()` and `ws_flow_list_refusal()`: a flow is no choice of its own box (#20047).

Tests: `tests/workspace_flow_box_lists_test.php`.

Related: docs/memory/workspace/workspace-flows-channel-select.md, docs/memory/workspace/workspace-flows-write-post-no-place.md, docs/memory/workspace/workspace-flows-canvas.md
