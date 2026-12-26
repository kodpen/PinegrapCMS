---
name: flow-owner-takeover
description: Take over on the Flows list: who may take the flow of an owner who is gone, what is closed, whose runs stay hidden, why Resume is refused, owner_gone in the API
module: user_write
---

## Who may take a flow over, and which one?
- Owner (2026-12-26, agent channel poll 550): a flow whose owner left the team, is disabled or deleted can be taken over by Manager and above (Designer, Administrator).
- `ws_flow_owners_gone()` (`includes/workspace/gone_flows.php`) says `deleted` or `left` (out of the team or disabled) by the team's own condition. `ws_flow_take_offered()` (pure): state not empty, live or paused, a manager in the team.
- A draft never published stays its owner's: it runs nothing, and nobody but its shares reads it.
- A User, a person it is shared with, a guest: no button, and the action refuses. No API route, MCP tool or assistant kind takes a flow over; a test keeps it so.

## What does the row say?
- "The owner's account was deleted" or "Its owner is no longer on the team". Who may act gets "Take over"; anybody else reads "A Manager, a Designer or an Administrator can take it over".

## What does Take over do?
- `ws_flow_take()` (`includes/workspace/flow_takeover.php`, loaded by the action `ws_flow_take` alone). One conditional UPDATE: the owner it was read with, still gone. Of two people pressing at once one gets it; an owner who came back meanwhile keeps it. Tried on MariaDB with the row locked between the check and the write (confirmed 1, 2026-12-26).
- The flow is paused, its anchor too; waiting starts are dropped; open runs are cancelled ("Cancelled: the flow was taken over.").
- Kept: shares (but the new owner's own row), versions, draft, variables with their values, the home channel. The web address too: its new owner says before the flow goes live whether it is renewed or kept (`flow-web-address-after-takeover.md`).
- A Site Log line, `workspace.flow.changed` with `taken_over`, and the bell line `flow_taken_over` for the people it is shared with.
- Its question says that the stored values and the past runs come with the flow, and that of those runs one reads the ones started in a channel one reads.

## Why is Resume refused afterwards?
- The version was published by the owner before: `ws_flow_resume_refusal()` answers `not_own`, and the canvas hides Resume (`resumes`). Publish checks every box with the new owner's rights and names the first one that fails.
- A home channel the publisher does not read is refused too (`ws_flow_home_refusal()`), for every publish: before, the first run met it.
- A table box whose table's owner has left names the box, not the table: whoever publishes may not reach it.

## Which runs does the new owner see?
- Not those that acted for an owner before (`ws_flow_runs.actor_id` is not the flow's owner: `ws_flow_run_before_owner()`): they hold what that owner could read. `ws_flow_run_access()` treats an editor there as somebody who may run the flow, so the channel a run was started in decides.
- Nobody tries their boxes again: they would act in the old owner's name. The counts of the boxes count the runs one reads.
- No column was added: the run already names whose rights it used.

## What does the API say?
- `owner_gone` (boolean) on WorkspaceFlow, in the list and on one flow.

Tests: `tests/workspace_flow_takeover_test.php`.

Related: docs/memory/workspace/gone-person-flows.md, docs/memory/workspace/workspace-flows-shares.md, docs/memory/workflow/decisions-made-product-297.md
