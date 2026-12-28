---
name: assistant-claude-asker-right
description: A write of Claude's, and a read of the site's records for a request, need the application owner's right and the asker's; how each is asked, what is refused and in which words
---

## Whose right does a write of Claude's need?
- Architect (2026-12-27): both, the asker's and the application owner's, never more than either. It holds for every general write that names a request (assistant-claude-request-reads.md).
- The asker is `requested_by` of the claimed request's own row, never something the call sends: for the daily summary, a scheduled message, a handed-over task and a flow's job it is the person who set or runs it. One who left the team or whose account is off gets nothing; the owner does not stand in for them.

## How is the asker's right asked?
- `ws_api_claude_asker_stop()` (`api_claude.php`) runs before the handler, from the router (`api/bootstrap.php`) and from the MCP tools (`mcp/tools.php`). It rehearses the write as the asker (`ws_api_claude_rehearsed()`: the application with the asker as its owner, a dry run, the answer caught) and lets the real one run only when that passes. A new write route follows without a line of its own; it must be rehearsable, which the test asks.
- `ws_api_viewer()` keeps its reader by person, not one a request, so that the rehearsal and the write do not share it. A handler that takes its reader from `api_current_app()['owner']` follows too; one that caches a person's right without their id would not.

## And a read of the site's records?
- Orders, customers, invoices, reports, pages, users: for a call that names a request (`request=<id>`) the key's permissions are capped by the asker's rights (`api_effective_scopes()`) and the read runs as them, so rights that go by row (contact groups, folders, forms) hold too: `ws_api_claude_asker_reads()`, from the router, the MCP tools and each entry of `POST /batch`.
- A flow job's token names the job's open request (`ws_api_claude_request_named()`), and the read runs as the person the job is for. The number alone passes the job's gate too (workspace-flows-assist-job-scope.md); its changes ask that gate, not a rehearsal.
- A read that names no request reaches what is open to everyone, once the key works for requests alone (claude-key-reach.md).
- No route and no MCP tool lists the parameter there, as with an assistant job's token; the routine's instructions name it. The Workspace's own reads are narrowed to the request's place instead.
- The owner of Claude's application is taken to be of the staff: rows only the asker reaches are not hidden from a read for them.

## And a write to a record of the site?
- Such a key makes none directly (403 `proposal_only`, `ws_api_claude_proposal_stop()`): a change is proposed in the answer and pressed by the person who asked, who needs the right for that record. Left to the key: the translations queue, a page's proposal and a drawing for one. Another application's key is not touched.

## What is told?
- 403 or 404 for the asker: 403 `asker_may_not`, one sentence, the same whether the thing is there or not. Refused to everybody in the same words (what no application does): the write's own refusal. A value that does not fit the asker (422, 409): their own answer.
- A read receipt on a line Claude writes is the writer's or staff's to ask for, so a member who asks Claude for one is refused.

Tests: `tests/workspace_claude_asker_right_test.php`, `tests/api_batch_test.php` (an entry of a batch).
