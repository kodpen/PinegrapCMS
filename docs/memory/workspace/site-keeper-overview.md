---
name: site-keeper-overview
description: Start file of the site-keeper-* cluster: an assistant that keeps the site by itself inside a permission a person gave; the binding decisions, the parts and which file holds each
---

## What is it?
- The Site keeper: one assistant a site, asked by its administrator to do named duties by itself, at a time or at an event. It writes its plan, an administrator allows it, and what was allowed is all it can read and do.
- It is not open: nothing offers it or sets one up, and it runs nothing unattended (`WS_SITE_KEEPER_OPEN`, `WS_SITE_KEEPER_ALONE`, both false). What is left is in `plans/site-keeper-steps.md`.

## What binds every part?
- Its rights are the stored permission and nothing else; it is no account and has no row of the user table (`site-keeper-actor.md`).
- The permission is read through `ws_keeper_permission()` alone and written through `ws_keeper_permission_write()`. A text of another version allows nothing, in the gate, the flows, the report and the summary.
- A right is allowed only as it was shown: by the mark of the proposal, inside the rights of who allows it (`site-keeper-permission-kept.md`).
- The row is read at every question, so a pause and a right taken away hold inside a running job.
- The site's settings lower what it may do and never raise it (`site-keeper-gate.md`).
- It asks nobody and waits for no answer: a thing is done, proposed, or not done with its reason in the job's log.
- Its flows are nobody's: they are not listed, opened, saved or run among a person's flows (`site-keeper-duties.md`).
- Where it is offered is asked of `ws_site_keeper_offered()` alone (`site-keeper-row.md`).

## Which file holds what?
- The record, its states and who may change it, the row in Site Settings › Assistants and agents: `site-keeper-row.md`.
- What it writes down for its next run: `site-keeper-notebook.md`; how that is kept clean, and the lesson from an Undo: `site-keeper-upkeep.md`.
- Who acts in its runs, and whom a failure is told to: `site-keeper-actor.md`.
- What a plan holds, its check, the cut to a person's rights, the estimate: `site-keeper-plan.md`.
- How the assistant is asked for the plan, and what a changed plan asks again: `site-keeper-plan-question.md`.
- Propose, Allow, taking away, the history, the trial week: `site-keeper-permission-kept.md`.
- The permission in a job: reads, changes, tools, MCP servers, who decides on a proposal: `site-keeper-gate.md`.
- What a run applies by itself, the guard before the write, the name on what it writes: `site-keeper-alone.md`; its open proposals: `site-keeper-waiting.md`.
- The duties as flows and the report channel: `site-keeper-duties.md`; their wakes, and the alert of a silent keeper: `site-keeper-wakes.md`.
- The second check, one mail a matter, what the quiet hours hold: `site-keeper-second.md`; the licence's answer and the stop for a faulty model version: `site-keeper-licence-answer.md`.
- What it may spend, what cuts a run, what pauses a duty: `site-keeper-allowance.md`.
- The mail at once: `site-keeper-report.md`; the summary by mail: `site-keeper-summary.md`.
- The ready duty "Daily digest" and whose the day's digest is: `keeper-digest-duty.md`; the ready duty "Watch security": `keeper-security-duty.md`.
- What a run is given and reads: `site-keeper-reads.md`; its ceilings of records and calls, what a cut run counts as: `site-keeper-ceilings.md`.
- What a run may claim, and what is refused: `site-keeper-checks.md`.
- What was tried of the box "Complete with an assistant" with nobody signed in: `site-keeper-proofs.md`.

## How is a new part added?
- A new right goes into the plan (`ws_keeper_plan()`), the cut (`site_keeper_plan.php`), the difference (`site_keeper_plan_difference.php`), narrowing (`ws_keeper_plan_narrow()`) and the gate in one PR; one the gate does not ask is no right.
- A new tool of a job is held by the gate or named in `ws_keeper_tools_not()`; a test is red until it is.
- A new reader of `ws_flows` skips the keeper's flows or stands in the closed list of `tests/site_keeper_flows_test.php` with its reason.
- Its file is loaded by the function that calls it, never by `functions.php` or `bootstrap.php`.

Related: docs/memory/workspace/workspace-flows-assist-areas.md
