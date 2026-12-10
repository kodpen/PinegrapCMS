---
name: agent-reach-steps
description: Steps AR1-AR7 of the plan agent-reach: what each adds to Pinegrap AI's tools and record kinds (mail, reports, notes, Data rows, comments, search, flow runs) and to the API
priority: 6
---

## How is a tool added? (every step)
- Name in `ws_ai_tool_names()`, declaration in `ws_ai_tools()` offered only while its scope is in `ws_ai_app()['scopes']`, a `case` in `ws_ai_tool_run()` with the asker `ws_ai_viewer()`, `ws_ai_seen_add()` on what was read. A record kind instead: `ws_ref_types()` with its search and resolve, its scope in `ws_ai_type_scope()`.
- Tests: `tests/workspace_channel_tool_list_test.php`, `tests/workspace_flows_parity_test.php`, and a rights test of its own (a person without the right, a channel closed to Pinegrap AI).

## What does AR1 change?
- `list_mail {box, status, unread, words, limit}` through the list's own filters (`ws_api_mail_list_filters()`), and `read_mail_conversation {id}`: its mails oldest first, text only, cut to the tool message's limit, files by name.
- Reach: the box's channel passes `ws_can_read_channel()` for the asker and `ws_ai_channel_allowed()`. A box kept in no channel is not read.
- A reply is the existing draft offer (`mail_draft`, "Open the reply draft"); nothing is sent, marked read or assigned. Memory: new `workspace/workspace-ai-reading-tools.md`.

## What does AR2 change?
- `read_report {report, period}`: an enum of the `/reports/*` routes (sales, visitors, traffic, search, top content, page clicks, lead sources, cart recovery, customer value, delivery, vitals), `seo.issues`, `seo.not_found` and the ERP reports (aging, VAT, profit, cash flow), each through its route's handler with the asker as the caller and the route's scope.
- A report the asker may not open in the panel answers a refusal in words. Figures only: no visitor's address, no customer row.

## What does AR3 change?
- Record kinds `note` (by the note's own visibility) and `table_row` (a Data table's rows under its share rights; search by word within tables the asker reads, at most 20 rows an answer), read by `search_records` and `read_record`.

## What does AR4 change?
- Record kinds `comment`, `campaign`, `return`, `subscription`, each under its group's read scope and the asker's panel right. A comment's text is outside data. An answer to a comment is proposed through the existing comment change kind; the step confirms Pinegrap AI's instructions name it.

## What does AR5 change?
- `search_messages {words, channel, from, to}` over `workspace.search`: each hit filtered by `ws_can_read_channel()` and `ws_ai_channel_allowed()`, the line cut at 300 characters with its channel and date.
- `search_records` for tasks takes assignee (`me` or a person), status and a due range; for calendar events a date range.

## What does AR6 change?
- `read_flow_runs {flow, limit}`: the last runs with state, the failed box and its sentence, for a flow the asker may read. `list_waiting`: the asker's open approvals, decisions and inbox lines, read only; nothing is decided or marked read.

## What does AR7 change?
- `GET /workspace/polls/{id}` (`workspace:read`, a tool): question, options with counts, state; voters' names only where the poll is not anonymous.
- `workspace.highlights.mine`, `workspace.tables.home`, `workspace.tables.deleted`, `workspace.channels.export`: each becomes a tool or gets its reason in `api/api-mcp-no-tool-routes.md`.
- Redirects: confirm the short-link routes cover the redirects screen (`platform/short-link-redirects.md`); if they do not, the step asks the architect before adding a route.
