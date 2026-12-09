---
name: workspace-flows-assist-limits
description: Limits and approval tab of the assistant box: who decides, decision time, the limits and their stops, token budget, hours (gate line eight), Report with live and quiet card
---

## Where is it?
- Keys in `ws_step_assist_normalize()` (`flow_assist_box.php`); the tab is `assets/js/workspace_flow_assist_limits.js` (`window.PGWsFlowAssistLimits`, in `workspace_flow.min.js` after the Permissions tab's file), tab `limits` of `sideTabs()` after `perm`; CSS in `backend_ws_assist.src.css`. Tests `tests/workspace_assist_limits_test.php`.
- Groups: Who decides on rows that propose; Decisions (Decision time, When the time ends, Partial approval); Limits; Hours; Report. Who decides, When the time ends and Partial approval: `workspace-flows-assist-deciders.md`. "Second pair of eyes", the first field of Decisions: `workspace-flows-assist-second.md`.

## Which keys, which defaults and bounds?
- `changes_max` 20 (1-`WS_ASSIST_CHANGES_MAX` 200), `time` seconds 1800 (60-7200, the tab shows minutes), `steps` 12 for one job / 6 a record of a list (2-12), `per_run` 20 (1-50, moved here from the Job tab, shown for a list only), `closes_in` 24 (1-720).
- `tokens` {kind none|share|number, value}: a share 1-100 of Pinegrap AI's daily allowance, a number up to 10,000,000 for another assistant; none by default. `overlap` skip|queue, `hours` {days 1-7, from, to HH:MM}, `live` true, `quiet_nothing` false.
- A box saved before has none of them and runs as it did: the defaults are the old constants, every day all day, Skip.
- `ws_step_assist_form()` hands the tab its bounds as `limits`.

## What stops a job?
- Between records `ws_assist_advance_verdict()` decides, in this order: time, changes, budget. `ws_assist_job_stop()` logs `stopped` with why time/changes/budget; the outcome is `partial` "Left unfinished" and the card names the limit ("The job reached its token budget.").
- Most changes is held to what the site's day has left: `ws_assist_changes_cap()` counts every change since midnight of a job that is not a trial against the site's `changes_day` (`ws_assist_changes_cap_of()` pure), in `ws_assist_start()` and in the advance.
- A trial uses none of the day: `ws_assist_changes_day_sql()` (pure) joins `ws_assist_jobs`, counts `COALESCE(j.trial, 0) = 0`. Its stale rows made jobs hit "This job has reached its limit of N changes" early (#14443, PR #14475).
- Pinegrap AI's day: a job of Pinegrap AI also stops between records (why `tokens`) once the flows used the site's `ai_share` (`workspace-flows-assist-site-card.md`).
- Token budget: `ws_step_assist_tokens_budget()` fixed into the job's `config.token_budget` when written; compared with the job's tokens between records, so one job of one request is held only by the counters.
- Longest time: the job's `config.time` (advance, hourly look); turns: `ws_assist_turns()`.

## Skip this time or Queue this run?
- `overlap`: `workspace-flows-assist-queue.md`.

## Hours changes may be applied?
- Gate line eight (`ws_assist_gate_answer()`, fact `hours_open`): a change outside the box's hours is `propose` at most, so it waits on the card. `ws_step_assist_hours_open()` uses the zone PHP runs in (the site's); the same time twice is the whole day; an end before the start runs over midnight and belongs to the day it starts on. No day chosen: never applied at once.

## Report?
- Report to (`channel_id`), from the Job tab; its problem leads here (`workspace-flows-assist-problem-go.md`).
- Show progress live off: the Working card shows only "The assistant is at work on the job." and Stop; a record read, skipped or handed over does not redraw it (`ws_assist_card_touch($id, true)`, `ws_assist_card_live()`). A job written before reads as live.
- No card when there is nothing to do: a list posts its card only once it found a record; a job that ended on nothing has its card deleted (`ws_assist_card_remove()`, the message row kept as deleted) and `card` empty.

Related: docs/memory/workspace/workspace-flows-assist-box.md, docs/memory/workspace/workspace-flows-assist-jobs.md
