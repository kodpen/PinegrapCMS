---
name: flows-assist-box-steps-4
description: Plan flows-assist-box, steps AB9 (level "Applies": written at once, Undo on the card, undo of a run, tier 3) and AB10 (Limits tab: who decides, closing, limits, hours, report)
---

## What does AB9 build?
- Pictures: `permissions` (the column "Applies", "Changes that cannot be undone"), `card-done`, `record`. Read first: `workspace/agent-risk-tiers.md`, `workspace/workspace-flows-assist-card.md`, `-record.md`.
- The fourth choice "Applies" on every row of the Permissions tab; the preset "Full" reaches it. Under the rows the switch "Changes that cannot be undone" with the line "deletion, price, order status" and the pill "tier 3"; key `tier3`, default off.
- At `apply` the tool `propose_change` stores the change and applies it in the same call: `ws_change_apply($actor, $id, true)`, journal `applied_by_kind` `assist`. A refusal of `ws_change_apply_check()` leaves it proposed, the reason in the log.
- Gate line six of `-areas.md`. The action `delete` is offered to a job where the catalogue has it.
- The card's row of an applied change: "Applied" and "Undo" while `ws_agent_undo_open()` holds (7 days). The undo is `ws_agent_change_undo()` made general (today it serves the agent only): one function, never a copy. The row then reads "Undone" with who and when.
- "Undo this run" on the done card and the job record, with "within 7 days": undoes every applied change of the job still open, newest first, and says how many it could not undo and why.
- Tests: apply and its refusal; tier 3 off, on in the box, on in both; a run's undo with one record changed since. Sandbox: a job applying two changes, one undone from the card.

## What does AB10 build?
- Pictures: `limits`, `deciders`, `card-second` (only "1 / 2 approvals"). Read first: `flows-assist-box-limits.md`, `-run.md`, `workspace/workspace-flows-assist-jobs.md`.
- A tab "Limits and approval" after "Permissions", in five groups.
- "Who decides on rows that propose": "The flow's owner", "Chosen people" (a people picker), "Everyone who writes in the channel" (and may change the record); `deciders` {kind, ids}. With chosen people "One is enough" or "Everyone approves" (`all`): approvals are job log lines `approved`, the row reads "1 / 2 approvals" and is applied at the last one; one refusal refuses it. Only a decider sees a row's buttons.
- "Decision time" (`closes_in`, as built). "When the time ends": "Close" or "Apply" (`on_close` `dismiss`, `apply`); "Apply" writes what nobody refused, is offered only where the area reaches "Applies" and never applies a tier 3 change. "Partial approval": "Go on with the approved" or "Apply none" (`partial`). The flow's own wait closes the job; no new clock.
- "Limits": "Most changes" (`changes_max`), "Most records" (`per_run`), "Longest time" (`time`), "Turns a record" (`steps`), "Token budget" (`tokens` {kind, value}: a share of the day's allowance for Pinegrap AI, a number for others).
- "If the job before is still running": "Skip this time" or "Queue" (`overlap`). A limit reached ends the job "Left unfinished" naming the limit. The constants of `-limits.md` become these keys' defaults and upper bounds. The site's `changes_day` (AB7) counts across boxes.
- "Hours changes may be applied": day chips and from, to (`hours`), the site's time zone; gate line eight.
- "Report": "Report to" moves here from the Job tab (`channel_id`); "Show progress live on the card" (`live`), "No card when there is nothing to do" (`quiet_nothing`). "Second pair of eyes" is AB24's: not drawn.
- Tests: each limit's stop; both outcomes of closing; one and all approvals; hours; a box saved before. Sandbox: a job closed by its time with "Apply".
