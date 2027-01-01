---
name: workspace-change-doors-hunt
description: Bug hunt of one proposed change decided through every door (card, discussion, own talk, task, job, waiting list, API): what was fixed, what was tried and reads clean, what was left (#24000)
module: assistant_panel
---

## What was fixed? (#24000)
- Applied over the API while its record had changed or was gone, a change stayed waiting; the same press on its card closes it (`workspace-flows-assist-deciders-api.md`).
- Set aside a moment after somebody applied it, a change answered "ok" at every door; a job's refusal was kept as one and, with "Apply none", took the job's other proposals with it. Now "Somebody has already decided about this proposal." (409 `already_decided`). A card of work with rows applied meanwhile says so too.
- A job's change to more than 40 records read "approved by" the person the job runs for, not who approved it.
- A job's card told everybody who may not decide that it waits for the person the flow runs for, that person included; it names the people chosen (`workspace-flows-assist-deciders.md`).
- In the Assistant and the Studio a card whose press was refused because it was over kept Apply and Dismiss until a reload; so did one whose answer was lost (`ui/assistant-panel-cards.md`).
- On a task a refused Dismiss left an applied change drawn as waiting; no message tells that screen of a change.
- The dashboard's Assistant card and `GET /workspace/my-day` counted a job's change that others decide (`ui/dashboard-v2-ai-card.md`).

## What was tried and is right? (sandbox, confirmed 1, 2026-12-31)
- Card and API alike: a record in the Recycle Bin waits and applies after the restore; a second press, a Dismiss after an Apply, somebody else's Apply, a manager's Dismiss.
- An answer lost on the way in a channel: the card turns by the next sync, and a second press writes nothing.
- "Everyone approves": a person approves once, two approvals write once, in one decision message.

## What was only read?
- Whoever left the channel or lost the kind's right is refused at each door by the rights they have at the press; an administrator or manager may set the change aside.
- A value edited after somebody approved it is refused (`ws_assist_diff_edit_refusal()`), so an approval stands for what was read.
- Undo, a proposed task and a flow's draft are each taken by one conditional UPDATE or lock; a write that dies is failed by `ws_change_sweep_stuck()`.

## What was left?
- The people a job's box chooses were told nowhere but on its card in the channel (#24011): a bell line and both lists since (`workspace-flows-assist-deciders-told.md`).
- Not walked: a phone's app, a screen reader, an MCP server's call against a real server.

Related: docs/memory/workspace/workspace-change-said-hunt.md, docs/memory/workspace/late-december-workspace-hunt.md
