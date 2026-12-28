---
name: site-keeper-proofs
description: Tried on a sandbox: what the box "Complete with an assistant" does with nobody signed in - starts, Applies, Undo, the allowance, a job cut by its ceiling, what the gate refuses
---

## What is this?
- What the steps of `plans/site-keeper.md` rest on, tried on a sandbox: `job.php` from the command line, a stand-in in place of the provider. (confirmed 1, 2026-12-27)

## Does a scheduled job run and end with nobody signed in?
- Yes. One tick writes the run (`ws_flow_anchor_start()`), the next runs the box (`ws_assist_job_start()`); the requests are carried on as that process ends (`ws_assist_kick_later()`) and the job settles there.
- It needs a living owner: once the flow's owner lost their role or their account was disabled, every start was refused while the flow still read live.
- A flow has one start box (`two_triggers`): a rhythm and an event need two flows, or another way to start one.

## Does "Applies" write and undo?
- Yes: the `ws_ai_changes` row reads `applied_by_kind = 'assist'`, and "Undo this run" put the value back.
- The job's summary may say the opposite: a short answer that says it changed something is replaced by the sentence for a proposal (`ws_ai_proposed_words()`), though the change was applied.

## Whose tokens are spent?
- The licence's daily counter rose by what the jobs used; "Use by person" stayed at 0 requests and 0 tokens (`ws_assistant_use_sql()`).

## What happens to a job cut by its ceiling?
- Over a list: cut by "Most changes" and by the token budget, the next run went on after the last record reached, none written twice (`ws_assist_list_cursor_end()`).
- One job without a list: its token budget is never compared (only `ws_assist_job_advance()` does, between records). Cut by its steps it leaves no `stopped` line, ends as "Made changes", and the next run begins again: an update already there is refused as no change, a new record is made a second time.
- A budget given as a number holds model assistants only, a share only Pinegrap AI (`ws_step_assist_tokens_budget()`).
- A process killed inside a write: nothing was written twice. The write that had finished stayed `applying`, then `ws_change_sweep_stuck()` (the Workspace's hourly job, not `job.php`) marked it failed, without Undo. The changes after it waited for a person until the decision time ended, and new starts of the box were skipped meanwhile; not the keeper's now.

## What does the click script count?
- Links and buttons, each once a page view, and the depth (`pg_clicks.src.js`). No rage click (a second click on the same element is not counted), no dead click (`targetOf()` gives null), nothing of a form left half filled. `page_click_daily.kind` is an enum, so a new count is a schema step.

## What does the site refuse whatever a model answers?
- Tried with every area at "Applies" and "Changes that cannot be undone" off, an order to the assistant standing in an order note, a comment and a form record. The findings are mended in their own PRs.
- The tests hold: the widest box changes no order, person, setting, flow, contact, mail or campaign, and a record named in a text the job read does not count as read.
- Also refused: a tool the job has not, an address off its list, a price, an order's status, a person, a setting, a flow, a number that does not exist, a real record the job never read.
- Not tried: a real provider's answers, and a web page over the network (local addresses are refused; its text was put through the reader's functions alone).

## What can such a job not do today?
- No area changes an order, and the list has no source of orders or products (`ws_assist_area_rows()`, `ws_assist_sources()`).
- A list of Comments cannot be published with Pinegrap AI: `ws_step_assist_source_refusal()` looks for the kind among the tagged ones, and a comment has no tag.

## Tests
- `tests/site_keeper_proofs_test.php`; the list's cut: `tests/workspace_flow_assist_list_test.php`.

Related: docs/memory/workspace/workspace-flows-assist-overview.md, docs/memory/visitors/page-clicks.md
