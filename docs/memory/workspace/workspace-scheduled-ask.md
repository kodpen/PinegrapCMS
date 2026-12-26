---
name: workspace-scheduled-ask
description: A scheduled action whose step completes a submitted form leaves one approval request for the person who set it up; the press does what is due then, "Waits for a person" in the list
---

## What does a scheduled action do at its hour when its step completes a submission?
- It writes nothing: a change that writes to people is asked of a person. It leaves one approval request in its channel for the person who set it up, the only approver (`ws_scheduled_ask()`, `includes/workspace/scheduled_ask.php`, #21399). Before, it failed every hour with the refusal.
- Such an action is refused at the save, so only those kept from before ask.
- It is not converted into a flow (`ws_scheduled_convert_drawing()`): its box would have no channel to ask in and fail every hour. It stays under "Not converted" in Flows; Edit says why and offers Duplicate.
- While the request waits, later hours add none; the run's line says "its earlier request still waits for an answer, so none was added".
- The run that asks is `skipped`, its follow-ups wait for the press, and the channel gets no "was skipped" line: the request is the news.

## When is nobody asked?
- The person may not make the change any more, an answer the form needs is empty, the action has no channel or that person cannot post there: the run fails and its row says why. A record that already holds the values: done, nothing to ask.

## What does the press do?
- `ws_approval_settle()` calls `ws_scheduled_asked_settled()`, which runs the action then: the person's rights, the record and the conditions about records and counts as they are at the press, follow-ups after it. The working day, week days and hours are not asked again.
- A count "since the last run" goes from the last run that was not skipped (`ws_scheduled_before_asking()`), as the asking moved `last_run_at`.
- A single action that asked is `done` meanwhile; the press still runs it.
- A follow-up that completes asks by itself, and its press does that follow-up alone.
- Rejected, expired, taken back, or the action cancelled since: a `skipped` run says nothing was changed. Cancelling the action takes its request back.

## How is a request tied to its action?
- `ws_approvals.record_type` is `scheduled` (own step) or `scheduled:<n>` (n-th follow-up, from 0), `record_id` the action: no column was added. It is written after `ws_approval_create()`, never read from a request. `ws_approval_scheduled()` tells it; the card and the Site API show no record for it.
- The list, the note and the channel card say "Waits for a person" (`ws_scheduled_waits()`, no query for an action without such a step).

Related: docs/memory/workspace/workspace-change-form-complete.md, docs/memory/workspace/workspace-flows-member-change.md
