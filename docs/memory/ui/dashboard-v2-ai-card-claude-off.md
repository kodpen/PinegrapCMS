---
name: dashboard-v2-ai-card-claude-off
description: Dashboard Assistant card while Claude is not connected: the pitch alone or the notice above questions, proposals and the field Ask the assistant; the agent note while no application agent is active
---

## What does the card show while Claude is off?
- Owner decision of 2026-11-21 (`workflow/decisions-made-panel-13.md`): Claude and the agents are two things on the card. Built in #10893; before it the card drew only the pitch while Claude was off. Builder `pg_dashboard_v2_ai_off_data()`, ready state `pg_dashboard_v2_ai_on_data()`.
- Nothing else to hold (no written digest, field, question or proposal chip): the pitch (screen 15): Connect Claude (`pg_settings_workspace_link('ws-claude')`, the one filled button) for a person with the Workspace settings right, Connections (`api_settings.php`) for role < 3, the administrator line for everyone else, and the MCP note.
- Otherwise the notice first (`pg_dashboard_v2_ai_notice()`: plug tile, "Claude is not connected", a quiet small Connect Claude or the administrator line), then questions, proposals with chips only, and the field "Ask the assistant" when the talk may be opened (Pinegrap AI on). No job box.
- Order on every state: notice or pitch, daily summary, questions, proposals, job box, the field, agent note.
- The header chip fills the frame's `.pg-dash-card-chip` slot from the renderer.
- Owner (2027-01-01): the notice and the pitch go; with no assistant the card offers all four kinds (`workflow/decisions-made-product-500.md`). Built by step ASC1 of `plans/assistant-card-redraw.md`; until it lands the card is as above.

## When is the agent note drawn?
- Last in the body while no application agent is active (`pg_dashboard_v2_ai_agent_active()` over `ws_agents_list()`: kind `app`, status `active`), Claude ready or not: grey block "Workspace agents", two lines, a quiet small "Connect an agent" (`pg_settings_workspace_link('ws-agents')`) for who may open the Workspace settings, else "An administrator connects agents in the Workspace settings."
- Its two lines, as built (architect, 2026-11-20; under 110 characters): "An agent is an application with its own key. It answers under its own name in the channels it is added to." / "A channel takes an agent from its menu, Agents in this channel. A channel for agents shows what each does."

Related: docs/memory/ui/dashboard-v2-ai-card.md, docs/memory/workflow/decisions-made-panel-13.md, docs/memory/workflow/decisions-made-product-500.md
