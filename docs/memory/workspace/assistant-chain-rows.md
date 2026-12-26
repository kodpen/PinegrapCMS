---
name: assistant-chain-rows
description: A chain of proposed changes in ws_ai_changes: chain_id and chain_position, change_chain.php (steps in order, which runs next, state of the whole chain), what other code does to a chain
---

## How does a row say it belongs to a chain?
- `ws_ai_changes.chain_id` (0: no chain; index `idx_chain`) and `chain_position` (1 and up). A row without a chain is read, applied and dismissed as any single card.
- A chain belongs to one person, `requested_by`: every reader takes chain and person, so a number met by chance opens nobody else's.

## Which functions read a chain?
- `includes/workspace/change_chain.php`, loaded with `require_once` where a chain is read, never by a bootstrap file (the loads stand at their ceilings).
- `ws_change_chain_read($chain_id, $person_id)` asks the database; `ws_change_chain_steps()` (order: position, then id), `ws_change_chain_state()` and `ws_change_chain_next()` are pure, over the rows' own `status`. No state of the chain is stored.

## What state is a chain in?
- The first step not finished decides. `applied`, `undone` (it ran and was put back) and `dismissed` (left aside) are finished and passed over.
- `pending`: `waiting`, and that step runs next. `applying`: `running`, nothing is next. `failed`, `stale` or a status not known: `stopped` at that step, nothing is next. No unfinished step: `done`. No rows: ''.
- Between two steps a chain reads `waiting` with `applied` above 0. Leaving the rest of a stopped chain means dismissing the failed step too, or it stays `stopped`.

## What does other code do to a chain's rows?
- An assistant job's new proposal for a record (`ws_assist_replaced_ids()`): the steps of one chain never replace each other, though they are on one record; a chain that would lose one waiting step loses all its waiting steps.
- The sweep of a change stuck in `applying` (`ws_change_sweep_stuck()`) and a new record that is gone (`ws_change_new_decided()`) turn the row `failed`: the chain reads `stopped` there.
- Dismissing one row sets that step aside alone. Closing a job's card dismisses all its pending rows, so whole chains.
- Deleting a channel's rows (`ws_threads_purge()`) takes whole chains; a contact merge moves `record_id` only. The lists and API answers show the rows singly, without the two columns.

## What must refuse a chain's row before chains are proposed?
- These apply a `pending` row one by one and know no order: `ws_change_apply()` from a card's Apply, `ws_agent_apply_within_tier()`, a talk's leave for one job (`assistant_talk_leave.php`), "Apply all" (`ws_assist_decide_all()`), `ws_assist_decide_apply()` and `ws_assist_decide_close()`.
- No row has a chain until a chain can be proposed, so none of them meets one yet.

Related: docs/memory/workspace/workspace-record-changes.md, docs/memory/workspace/agent-risk-tiers.md, docs/memory/workspace/workspace-flows-assist-answers.md
