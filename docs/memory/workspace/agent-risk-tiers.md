---
name: agent-risk-tiers
description: Agent risk tiers (agent_tiers.php, A7): the tier of a change, when an application agent's proposal is applied at once, the undo journal in ws_ai_changes (step 11.0.174), who may undo and when
---

## What are the tiers?
- 1 reading and messages, 2 a reversible record change, 3 an irreversible one. `ws_change_tier()` reads the catalogue (`ws_change_types()`): a deletion, an order's documents, `money` fields, every change of `ws_change_tier3_types()` (erp_account, erp_quote, user), an unknown kind, action or field (also `create`-only and `members` fields) are 3; the rest of a known kind is 2.
- `ws_change_tier3_fields()` adds: an order's `status` / `cancellation_reason`, a stock `quantity`, a product's `track_stock` / `backorder`, a contact's `member_id` / `expiration_date` (Owner (2026-12-19): these four, `agent-tiers-hunt.md`), and a submission's `complete`: a change that writes to people is asked of a person (`workspace-change-form-complete.md`).
- An assistant job's tier and a flow's change box read the same map: `workspace-flows-assist-applies.md`.
- A kind marked `create_reversible` counts its create-only fields as fields: the file kind's canvas save is tier 2 (`agent-canvas-save.md`).
- The channel-agent row's `tier` (`ws_channel_agents`, default 1) is set only by a channel manager (`agent-registry.md`). Out of range reads as 1 (`ws_agent_tier_allows()`, `ws_agent_tier_clean()`).

## When is a change applied at once?
- Only on `workspace.changes.propose` in a channel, with the key of a `kind = 'app'` agent's application that has an allowed row in that channel while active (`ws_channel_agent_tier_of()`: highest row). A paused or off agent's stay cards. OAuth, assistants and task proposals stay cards.
- An active app agent's application is in `ws_assistants()`, so `ws_api_is_assistant()` holds for its key; on this route only, `ws_api_agent_key_proposes()` lets it through when every assistant of that application is an `agent:` one (no Claude, Pinegrap AI or model agent). The task route and handing a task over still refuse it.
- `ws_agent_apply_within_tier()` runs after `ws_proposal_store()`: when every change of the call is within the tier (`ws_agent_applies_at_once()`, tier at least 2), each goes through `ws_change_apply($owner, $id, true)`, as the person the key acts for, with all checks. One change above the tier keeps the whole call a proposal. The decision says it was applied and may be undone; the row gets `applied_by_kind = 'app'`; the API answer gives the changes as applied.

## How is it undone?
- Journal: the `ws_ai_changes` row itself (decision #8243, `workflow/decisions-made-schema-13.md`): `status` gains `undone`, `applied_by_kind`, `undone_by`, `undone_at` (`upgrade_2026_11_0_ws_agent_undo()`, enum widened from what is there). Before values: `fields`.
- `ws_agent_change_undo()` (panel action `ws_agent_change_undo`, the card's Undo button): a member who may post in the channel and `ws_change_allowed()` the kind, within 7 days of `decided_at` (`WS_AGENT_UNDO_SECONDS`, `ws_agent_undo_open()`).
- `ws_agent_undo_reverse()`: an update is written back from `from`, checked against `to`; a create is deleted (only kinds with `delete`); a tier 3 change or a field with no column cannot be undone.
- The swapped row goes through `ws_change_apply_record_check()`, so a record changed since refuses. Claimed by a conditional UPDATE to `undone`, given back to `applied` when the write fails.
- Also an assistant job's change (`assist`, `ws_agent_undo_kinds()`): `workspace-flows-assist-applies.md`; an e-mail's state always: `pinegrap-ai-mail-state.md`; a write of the memory always, a removed record too: `assistant-memory-writes.md`.
- No MCP tool: undoing is a person's act. `GET /workspace/changes` shows status `undone`.
- A new contact or event edited since is not deleted: `agent-tiers-hunt.md`.

## Does a share link ask?
- No: tier 1, at once (`share-links.md`, `workflow/decisions-made-workspace-49.md`).

## And in flows?
- Asks every time: `sale-flags-ask-a-person.md`.
- Ask an agent: `agent-flows.md`; runs an agent starts within its tier: `agent-flows-start.md`.
