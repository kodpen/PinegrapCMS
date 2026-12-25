---
name: agent-guide-job-recipes
description: The guide's recipes for an assistant's everyday jobs (variant product, every product field, work given out, decisions, plans, a screen filled): where each text stands, what holds them together
module: agent_guide_store, agent_guide_workspace
---

## What are the job recipes?
- Sub-topics of the guide's store and workspace topics, read with `guide_read` as `<topic>/<name>`: `store/variant-product`, `store/product-fields`, `workspace/give-out-work`, `workspace/decisions-to-tasks`, `workspace/plan-for-people`, `workspace/own-plan`, `workspace/fill-screen`.
- Each says when it is used, what to ask the person first, the tools in order with their fields, what the card shows and what cannot be done.

## Why does the guide hold them, and not a skill alone?
- The Claude desktop app loads no skill from a connector (`claude-skills-over-mcp.md`). The skills `products` and `workspace-tasks` say the same and point at the recipe.

Related: docs/memory/api/agent-guide-engine.md, docs/memory/api/mcp-skills.md, docs/memory/designer/assistant-recipes.md
