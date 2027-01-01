---
name: dashboard-v2-ai-card-foot
description: The foot of the dashboard's Assistant card: the faces and the count of the assistants that work, what is left of Pinegrap AI's daily allowance, the button to Assistants and agents; who sees which part
---

## What stands in the foot?
- Last in the ready state, under a thin line: at most four faces (`PG_DASHBOARD_V2_AI_FACES`), "{n} assistants work" and who they are, "Pinegrap AI allowance" with "{n}% left" and a bar, the button "Assistants and agents" (`pg_settings_workspace_link('ws-agents')`). The state without an assistant has no foot.
- Built by `includes/dashboard/v2/ai_foot.php`, data key `team`; drawn by `teamFoot()` of `pg_dash_cards_assistant.js`, classes `pg-dash-ai-team*` and `pg-dash-ai-left*`.
- Who works: Pinegrap AI and Claude by name, the model assistants and the agents by number, then "Claude is not connected" while it cannot answer. Order as in the head's chip.

## Whom does it count?
- Those that can answer (`pg_dashboard_v2_ai_able_keys()`, the chip's own rule). One that is switched on but lacks its key or licence does not work and is not counted; none can answer: no faces and no count, as the chip already says "not ready".

## When is the allowance drawn?
- Pinegrap AI is on, the account menu's licence card shows the figure (`pg_dashboard_v2_ai_licence_shows()`: a key, and a licence the session knows to be valid) and the share left is known. No daily limit, a new day not read yet, or no figure: nothing is drawn.
- It reads the figure the site kept last (`ws_ai_allowance_figures(pg_ai_quota(), time())`) and the session's licence state. The card never calls `license_check()` or `ws_ai_quota_refresh()`: both may ask a server.

## Who sees the button?
- Who may open the Workspace settings. "May use assistants" off changes nothing in the foot.

## What does it cost?
- Two queries more (50 before, 52 after), no measurable time: 35 to 43 ms with it, 37 to 40 ms without, in turn on a sandbox (2027-01-01).

Tests: `tests/dashboard_v2_ai_test.php`. Related: docs/memory/ui/dashboard-v2-ai-card.md, docs/memory/ui/dashboard-v2-ai-card-states.md, docs/memory/platform/license-check.md
