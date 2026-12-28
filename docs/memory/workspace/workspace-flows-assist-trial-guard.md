---
name: workspace-flows-assist-trial-guard
description: How the assistant box's trial writes nothing: one guard in propose_change, its proposal kept stale, held questions and notes, the tool walk, the refusal on every apply path (AB19)
---

## How is nothing written?
- One guard: `case 'propose_change'` of `ws_assist_tool_run()`, past the gate, hands a trial job's proposal to `ws_assist_trial_propose()`: the limit and `ws_ai_propose_change()` run on `$state['trial_changes']`, so the answer stores nothing. Every writing tool (write_translation, propose_page_text, propose_form, propose_record, mark_checks, propose_page) ends there.
- An outside assistant's trial (Claude, an app agent) writes through its job route: `ws_assist_api_changes_propose()` keeps those changes `stale` too (`ws_assist_api_trial_keep()`), never pending or applied.
- `ws_assist_trial_keep()` writes the row under the trial job with status `stale` (no card, request id kept): `ws_ai_changes.status` is an ENUM and AB19 adds no schema step (architect, agent channel message 851).
- Never pending: the job does not wait, apply-at-once skips it, `ws_assist_counts()` counts it rejected. The read says the arrow a run would leave by in the record's "Job ended" line, and drops the job's pill.
- No hourly look waits on a trial: a read past the box's Longest time stops it (`ws_assist_job_stop()`, `time`); records not reached read "Not reached".
- `ask_question` and `note_for_next_time` call `ws_assist_trial_held()` at their own case: the question is logged (`question` with `text`), nobody is asked, the item is not marked; a note is not kept. So do the makers (pictures, designs, live pages, documents, a post's draft, a scheduled action, a bulk change), logged as `would`.
- A bulk change and an edit of a live page are held after their limits and refusals, so a trial is refused what a run is. A bulk change is kept in `$state['trial_changes']` with its number of records, so the most changes of the box hold several together.
- "Made things a run" holds in a trial too: each new thing takes a place in `$state['trial_made']` (`ws_assist_trial_made()`), the same call again and a change of a design none. Before #22806 a trial never met either limit and promised more than a run gives.
- `ws_assist_trial_tool_kinds()` names every tool (read, end, propose, send); the test walks `ws_assist_tools()` and the cases of `ws_assist_tool_run()` and fails for a tool it does not name.

## Where is a trial proposal refused?
- `ws_change_apply_check()` asks `ws_assist_trial_refusal()` (its job's `trial`) before the state check, so the panel's Apply, the API and MCP route (`ws_api_changes_apply()`) and Approve all (`ws_assist_decide_all()`) refuse it. Tested on each path.
- The drawer: `ws_assist_diff_context()` marks a trial job's change `trial` and reads its entry by request (`ws_assist_trial_entries()`): no button to decide, foot "Trial · nothing is written".

Related: docs/memory/workspace/workspace-flows-assist-trial.md, docs/memory/workspace/workspace-flows-assist-jobs.md
