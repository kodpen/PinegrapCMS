---
name: request-steps-status-sharer
description: "Rules of a running request of an assistant: no opened inspection in it nor in a flow's run; a shared flow or table reads as on the asker's screen; a cancelled one runs no further tool"
---

## Whose inspection of a private channel counts?
- Architect (2026-12-25): an opened inspection counts only for the person whose session it is, in a page they opened; a request's viewer never has one, whoever's session carries the loop. A flow's run counts like a request, also when its owner starts it on their own page.
- `ws_audit_open($channel_id, $viewer)` (`access.php`) decides: staff, the session's signed-in person, their own mark, no staff in the channel. A caller passes the viewer it reads for.
- A request is known two ways: its viewer carries `of_request` (`ws_ai_viewer()`), and the loops take each step inside `ws_request_carry()`, so a tool that reads the person again by id gets the same answer. `pg_file_open_inspects()` (`file_open.php`) asks the same for files.

## Which loops take their steps inside ws_request_carry()?
- `ws_ai_kick()`, `ws_model_agent_steps()` and `ws_mcp_agent_kick()`. A new runner of requests does the same.

## Where does a flow's run leave the inspection out?
- `ws_flow_advance()` carries each box and each look at a waiting box inside `ws_request_carry()`: a start by hand, "Try again", a form's start and the open screens' `ws_tick` all go through it.
- What decides a start is carried too: `ws_scheduled_run()` in `ws_tick`, and `ws_scheduled_execute()` under "Run now" (`actions.php`, `flow_anchors.php`). A new caller on a screen does the same.
- `ws_person_key()` has a key of its own while a step is carried, so an answer the page kept is not the run's, nor the other way round.
- Architect (2026-12-26): a flow's run reads what its owner may read without an inspection, and the check at publishing (`ws_flow_publish_check()`) and "Try this box" (`ws_flow_box_try()`, every trial) ask the same, in the run's own sentence. The run chosen for a trial is read as the person's page reads it.
- `ws_tick` carries task reminders and overdue notices too.

## What about whoever shared a record?
- Architect (2026-12-26): a share is the right of whoever received it, given while the sharer was on the staff. A request reads a shared flow or table as its asker's screen does: a disabled sharer's stay open, since disabling can be undone and the team goes on reading them.
- What a disabled account loses is acting: nothing runs, is written or is asked in its name (`flow-disabled-owner-hunt.md`). A request that starts such a flow is refused as the screen is; a row it writes in a shared table is its asker's.
- The sharer's role is asked anew with the rest: `ws_flow_share_owner_kind()` closes a flow's shares while its owner is a role-3 member, on a screen and in a request. A table's shares hold while its owner is in the team (`ws_wtable_owner_present()`).
- What ends is the share: the tool answers that there is no such record, and the request goes on in its own place.

## When does a cancelled request stop?
- Architect (2026-12-25): a cancelled request runs no further tool: its status is read before each tool call of the round, not only at the answer. A tool already running finishes what it writes; nothing is cut in the middle of a write.
- `ws_request_still_runs()` (`request_place.php`), first in `ws_request_step_ends()`: the row is `sent` or `running` with the `claimed_at` this run took. Closed by another door, or put back in the queue by a save of the asking message, it stops without a reason of its own.

## How is it tried?
- `tests/workspace_request_steps_test.php`: two members of staff and one session; the sharer lowered and disabled between two calls and between two rounds; a flow's boxes in its owner's session; the request ended while a tool runs and while the model writes.

Related: request-rights-each-step.md, request-place-by-access.md, workspace-flows-shares.md, workflow-table-shares.md, flow-disabled-owner-hunt.md
