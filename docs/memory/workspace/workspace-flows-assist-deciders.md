---
name: workspace-flows-assist-deciders
description: Who decides on an assistant job's proposals (flow's owner, chosen people one or all, everyone in the channel), When the time ends (Close / Apply), Partial approval
---

## Where is it?
- `includes/workspace/assist_deciders.php` (prefix `ws_assist_decide_`, `ws_assist_approval*`, `ws_assist_decider_*`); the first groups of the "Limits and approval" tab (`assets/js/workspace_flow_assist_limits.js`, `drawDeciders()`, `drawDecisions()`).

## Which keys?
- `deciders` {kind owner|chosen|channel, ids (up to `WS_ASSIST_DECIDERS_MAX` 10), need one|all} (`ws_step_assist_deciders_normalize()`): chosen with nobody is owner; `all` only with two people or more.
- `on_close` dismiss|apply ("When the time ends": Close / Apply), `partial` go|none ("Partial approval": Go on with the approved / Apply none).
- A box saved before: owner, Close, Go on.

## How is a change decided?
- `ws_change_apply()`, `ws_change_dismiss()` and their `*_check()` (changes.php) hand a job's change to `ws_assist_decide()` / `ws_assist_decide_check()` first; they answer null and today's routes decide when `ws_assist_decide_routed()` is false (owner + Go on), while `ws_assist_deciding()` is on, or while the job applies at once (`ws_assist_applying()`). So every door goes through here.
- Decider (`ws_assist_decider_is()`): owner = the person the flow runs for approves, they or staff set aside; chosen = a named person who writes in the report channel; channel = who writes there and may change the record (`ws_change_allowed()`).
- An approval logs `approved` {change, by}; approvals are counted from the log (`ws_assist_approvals_of()`), one person once.
- Nobody's yes writes a change while the person the flow runs for is gone, does not write in the channel or may not change the record (`ws_assist_decide_actor_refusal()`): the row says so and offers only Dismiss.
- An approval still short of complete answers ok with `waiting => true`, nothing written. Approve all counts it apart: "2 approved, waiting for the other deciders.", amber toast.
- Complete (`ws_assist_approvals_need()`: all chosen with `all`, else 1): the change is written by `ws_change_apply()` in the name of the person the flow runs for (`ws_assist_decide_apply()`), and the row's `decided_by` is set to who completed it, also while a bulk change is still being written.
- A refusal sets the row aside, whatever approvals it had, and logs `declined`; after the row was applied it is refused.

## What does Apply none do?
- An approved row is held (pending) until every proposal has its approvals and no question is open, no request at work; then all are written. One refusal sets aside what waits and what comes later. `assist-apply-none-whole-job.md`.

## What does the card show?
- `ws_assist_decide_entries()` rewrites each pending entry for the reader: `can_apply` only for a decider who has not approved yet, `can_dismiss` only for a decider, and `approvals` "1 / 2 approvals (Ayşe)" or what it waits for; `ws_assist_card_change_row()` adds it to the row's line. Who decides nothing sees See the difference, the pill "Proposal" and whom it waits for (`ws_assist_decide_waits_for()`).

## What happens when the time ends?
- A job whose run was stopped: `assist-stopped-job-closes.md`. The hourly look past `decide_until` calls `ws_assist_decide_close()`. Close: every pending proposal "Closed unanswered.". Apply: each that the gate answers `apply` for now and that is not tier 3 (`ws_assist_change_tier()` < 3) is written as `applied_by_kind` assist (Undo on the card), log `decided` {applied_on_close}; the rest close (`ws_assist_close_plan()`); with Apply none one that may not be written closes them all.
- The tab offers Apply only while an area of the Permissions tab is at "Applies" (`appliesSomewhere()`); one kept from before still shows.

Related: docs/memory/workspace/workspace-flows-assist-limits.md, docs/memory/workspace/workspace-flows-assist-card.md, docs/memory/workspace/workspace-flows-assist-applies.md, docs/memory/workspace/approval-disabled-person.md
