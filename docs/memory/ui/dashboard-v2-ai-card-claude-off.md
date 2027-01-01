---
name: dashboard-v2-ai-card-claude-off
description: Dashboard Assistant card: the note on Workspace agents drawn above the foot while no application agent is active, its lines and its button
---

## When is the agent note drawn?
- Above the foot while no application agent is active (`pg_dashboard_v2_ai_agent_active()` over `ws_agents_list()`: kind `app`, status `active`), Claude ready or not: grey block "Workspace agents", two lines, a quiet small "Connect an agent" (`pg_settings_workspace_link('ws-agents')`) for who may open the Workspace settings, else "An administrator connects agents under Site Settings › Assistants and agents."
- Its two lines, as built (architect, 2026-11-20; under 110 characters): "An agent is an application with its own key. It answers under its own name in the channels it is added to." / "A channel takes an agent from its menu, Agents in this channel. A channel for agents shows what each does."

Related: docs/memory/ui/dashboard-v2-ai-card.md, docs/memory/workflow/decisions-made-panel-13.md, docs/memory/workflow/decisions-made-product-500.md
