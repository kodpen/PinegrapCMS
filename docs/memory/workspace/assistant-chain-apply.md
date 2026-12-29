---
name: assistant-chain-apply
description: How a chain of proposed changes is proposed, checked and applied step by step: what is refused, what a step waits on, naming an earlier step's record, who applies it, stop and go on
---

## How is a chain proposed?
- `propose_change` with action `chain`, or the parameter `chain` of `workspace.changes.propose`, its task twin, a job's route and an assistant's answer (#21577), where neither `changes` nor `chain` alone is required: two to eight changes, written in one transaction or none (`change_chain_steps.php`). One chain an answer (a second: assistant-chain-second-record.md); its steps count in the ten changes of an answer.
- No step on what an earlier step deletes.
- Never a step: a bulk card, a kind that is a person's alone, a deletion for good, a receipt with direction `payment`, a password link (`ws_change_chain_kept_out()`).
- The channel route's tool is 4,027 bytes with every kind there is (2026-12-26); `tests/change_kinds_text_test.php` keeps it under 4,036. A new word there is paid for by another; a site without every module shows a smaller figure.

## What does "hangs on" a record mean?
- One record is related to every step: the one a step changes, one in its ids fields or id columns, one tagged in its words or a task's `refs`, or a column its kind names under `hangs` (`ws_change_chain_about()`, `ws_change_chain_related()`). Otherwise the chain is refused.

## When is a step taken that is refused now?
- Only when an earlier step on the same record lifts the one refusal it meets. A kind's `lifts` names it by key; `ws_change_refusal_key()` says which key a refusal is. The keys: `assistant-chain-order-documents.md`. A step on another record lifts nothing.

## How does a step name a record not made yet?
- `step:2` in a field that takes ids, or as its `id`: only an earlier step that makes a record. It is resolved and checked whole again right before its own run. Its fields go by a single change's names; its card and the API give no old value.

## Who applies it, and how?
- Only the person who asked, one step a request: action `ws_ai_chain_step` (`chain_id`, `do`, `position`, `choices`), `ws_change_chain_act()` in `change_chain_apply.php`. `do`: `step`, `again` (go on from the stopped step), `skip` (leave out any waiting step), `leave` (close the rest, the failed one too).
- The chain is locked for a press and `position` must be the step it stands at (of a `skip`, the one left out), so of two presses one runs and the other is told the chain moved on. Rights are read again for each step.
- A failure or a changed record stops the chain; what ran stays. A record already as the step wants it counts as done. After a request that died in a step, only a plain update is run again.
- An applied step is undone alone, not while a later applied one stands on it. A chain is never undone as a whole.

## What about an application, a tier, a leave, "Apply all" or a flow?
- All refuse a chain's row: `ws_change_apply()` and `ws_change_dismiss()` do, and only `ws_change_chain_run()` passes the chain's number. An answer with a chain has none of its changes applied by a tier.
- In a flow's box with deciders a chain has one decider, the person who asked. It is not counted among what the box decides, and the end of the box's time applies no step of it: it closes those still waiting.

## How do the switch and the tick work in a chain?
- `choices` of a press is a list of keys for the step that runs, never from the proposal. Without its tick a step stays `pending` and the chain waits there; it is not stopped.

## What does an assistant read before it proposes?
- An order read by an assistant carries `can_now` (`change_chain_order.php`): the status it may take, whether it can ship and why not, and each ERP document's state from `erp_order_flow_state()`. They need the person's ERP right and `erp:read`.

Tests: `tests/workspace_change_chain_*_test.php` (SQLite child process, `tests/helpers/change_chain_run.php`).

Related: assistant-chain-card.md, assistant-chain-rows.md, workspace-change-choices.md
