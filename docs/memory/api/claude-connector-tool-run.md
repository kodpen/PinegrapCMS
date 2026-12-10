---
name: claude-connector-tool-run
description: Every MCP tool a connection by sign-in with the All preset is offered, called once through mcp.php on a sandbox (KS3, 2026-12-10): 449 tools, what failed, what was fixed, issue #14915
---

## What was run?
- On 2026-12-10, a sandbox (`tools/setup_sandbox.sh`) with the store, Workspace, ERP and translations on. The OAuth application held every scope of the administrator; the token was issued for `mcp` with the All preset's 28 scopes (`api-oauth-consent-presets.md`): every read but the left-out ones, plus `workspace:write` and `tasks:write`.
- `tools/list` on `mcp.php` (protocol 2025-06-18) offered 449 tools: 306 reads, 143 writes. Every write takes `dry_run`. Each was called once through `tools/call`: a read as it is, a write with `dry_run` true.
- Record ids came from the lists read first; a few Workspace records (a channel, messages, a note, a table with a column and a row, a flow, a label, a task) were made for real beforehand so the id tools had something to read.
- For the run only: `api_require_https` off (no TLS on the sandbox) and the application's rate limit raised from 120 a minute.

## What came back?
- No `server_error`, no JSON-RPC error, no answer that was not JSON; the slowest call took 1.4 s. A dry run wrote nothing (row counts checked).
- 316 answered: 230 reads, 86 writes. 133 refused with a code and a sentence naming the record or the field: 98 `not_found` (records the sandbox lacks: ERP documents, mail, bookings, designs, campaigns), 20 `validation_failed`, 11 `forbidden`, four others.
- The 11 `forbidden`: the canvas and live-page writes (only an agent of the channel draws: an OAuth connection passes when its application is one, `ws_api_canvas_agent()`), the general memory (only for whoever may write in an agent channel) and moving another person's note. Each says why.

## What was fixed?
- A refused table write answered "Refused: name_empty." `ws_api_wtable_message()` now gives the table screen's sentence with the code in brackets ("Give it a name. (name_empty)"); a code with no sentence is still "Refused: <code>.". Test: `tests/workspace_api_wtables_test.php`.
- Three 404s named their record by a word the Turkish shard keeps as a verb ("Engelle bulunamadı", "Güncelle bulunamadı"): a titled block, a highlight and a language update now answer their own sentence. Test: `tests/api_not_found_labels_test.php`.
- Wording that told the model what to do: `guide_read` ("Read start first…"), `workspace_channel_groups_delete` ("Ask a dry run first…"), `workspace_flow_choices_get` ("Draft with it…") and the office edit ("Read the file first…") now describe instead. `tests/mcp_tool_budget_test.php` fails on such wording in any tool or parameter description; the two form writes wait on #14917 (their line in `includes/mcp/tools.php`, held by step KS2 that day).

## What is left?
- #14915: `workspace_flow_choices_get` (about 112 KB of JSON, sent twice in an MCP answer) and `workspace_flow_kinds_list` (about 61 KB) answer far more than their task; no filter reads a part.
- No route marked `moves_money` was offered: the All preset ticks no record write. Step KS2 (built beside this run) takes them away from a sign-in connection even when a write is ticked (`api-plugin-scopes.md`).
- Every answer carries its body twice (text and `structuredContent`), as the protocol asks; `orders_list`'s default page (50 orders) is 48 KB.
- Each tool's "Guide: <topic>." line and `forms_submission_reply`'s "send only what the user asked for" (not offered under All) were kept: the guide is the server's own, and the reply line is a safety rule.
- The pinegrap://guide resources keep "Read start first" (`includes/mcp/resources.php`, held by step KS1 that day).

Related: docs/memory/api/api-mcp-server.md, docs/memory/api/mcp-tool-budget.md, docs/memory/api/api-oauth-consent-presets.md
