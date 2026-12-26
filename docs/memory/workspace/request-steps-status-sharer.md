---
name: request-steps-status-sharer
description: Three rules of a running request of an assistant: no opened inspection counts in it, whoever shared a flow or a table is asked anew, a cancelled or restarted one runs no further tool
---

## Whose inspection of a private channel counts?
- Architect (2026-12-25): an opened inspection counts only for the person whose session it is, in a page they opened; a request's viewer never has one, whoever's session carries the loop.
- `ws_audit_open($channel_id, $viewer)` (`access.php`) decides: staff, the session's signed-in person, their own mark, no staff in the channel. A caller passes the viewer it reads for.
- A request is known two ways: its viewer carries `of_request` (`ws_ai_viewer()`), and the loops take each step inside `ws_request_carry()`, so a tool that reads the person again by id gets the same answer. `pg_file_open_inspects()` (`file_open.php`) asks the same for files.

## Which loops take their steps inside ws_request_carry()?
- `ws_ai_kick()`, `ws_model_agent_steps()` and `ws_mcp_agent_kick()`. A new runner of requests does the same.

## What about whoever shared a record?
- Architect (2026-12-25): the sharer's role is asked anew with the rest, at the same moments; lowered or disabled during the run ends it the same way.
- A flow: `ws_flow_share_owner_kind()` reads its owner anew at each ask; its shares reach the request while the owner is no role-3 member and is not disabled. A table: `ws_wtable_owner_present()`, its owner in the team and not disabled. A disabled sharer is `ws_request_sharer_off()`.
- What ends is the share: the tool answers that there is no such record, and the request goes on in its own place.

## When does a cancelled request stop?
- Architect (2026-12-25): a cancelled request runs no further tool: its status is read before each tool call of the round, not only at the answer. A tool already running finishes what it writes; nothing is cut in the middle of a write.
- `ws_request_still_runs()` (`request_place.php`), first in `ws_request_step_ends()`: the row is `sent` or `running` with the `claimed_at` this run took. Closed by another door, or put back in the queue by a save of the asking message, it stops without a reason of its own.

## How is it tried?
- `tests/workspace_request_steps_test.php`: two members of staff and one session; the sharer lowered and disabled between two calls and between two rounds; the request ended while a tool runs and while the model writes.

Related: request-rights-each-step.md, request-place-by-access.md, workspace-flows-shares.md, workflow-table-shares.md
