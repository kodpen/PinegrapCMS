---
name: bug-hunt-areas-agent-tiers
description: Bug hunt of the agent risk tiers and the agent instructions text (2026-12-08): a paused agent's changes applied at once, the tier and the wake rules missing or wrong in the instructions, fixed
---

## Which area and files?
- `includes/workspace/agent_tiers.php` (tier of a change, what a channel-agent row allows, apply at once, undo) and `includes/workspace/agent_instructions.php` (`GET /workspace/agent-instructions`); `agents.php`, `agent_queue.php`, `api_proposals.php`, `api_canvas.php` read only. Tests `tests/workspace_agent_tiers_test.php`, `tests/workspace_agent_instructions_test.php`.
- Hunted in the PR `[iş] Bug hunt — agent risk tiers and instructions`.

## What was fixed?
- A paused or switched-off agent (Agents card) still had its tier 2 and 3 changes applied at once: its application key keeps working on `workspace.changes.propose` and the canvas save, and `ws_channel_agent_tier_of()` read every allowed row whatever the agent's status. The query (`ws_channel_agent_tier_sql()`) now counts an active agent only, as the flows' `ws_flow_start_agent_tier()` already did; a paused agent's changes stay cards.
- The instructions said every record change an agent proposes stays a proposal, so an agent with tier 2 or 3 told the asker to apply what the site had already written. Each channel's line now names its tier above 1 (`ws_agent_instructions_tier()`), and the "What you make" line says such a change is applied at once and the answer says it is done.
- Under the `all` and `prefix` wake rules only a person's message wakes an agent (`ws_agent_wake_matches()`), but the text said "every message": an agent waited for another agent's message that never woke it. It now says "every message a person writes" and "a message a person starts with".

## What was read and found right?
- `ws_change_tier()` and `ws_changes_tier()` against the catalogue (deletion, money, order status, tier 3 kinds, unknown fields, `create_reversible`), `ws_agent_applies_at_once()` (one change above the tier keeps the whole call a proposal), `ws_agent_undo_reverse()`, `ws_agent_undo_open()`, the undo's claim and release, the decision's tag.
- The instructions' doors, the poll loop line, the peer lines, the MCP address, that no key or secret reaches the text.

## What was left, and why?
- `ws_channel_agent_tier_of()` gave 0 instead of 1 with no row; no caller was misled (0 allows nothing). Now read through `ws_agent_tier_clean()`. The same `allows($t, $t)` idiom in `assist_agents.php` reads only existing rows (tier NOT NULL, default 1), so it was left.
- A canvas save has no Undo: by design (`workspace/agent-canvas-save.md`).
