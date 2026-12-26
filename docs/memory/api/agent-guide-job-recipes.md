---
name: agent-guide-job-recipes
description: The recipes for an assistant's everyday jobs (variants, work given out, decisions, plans, an open screen filled) in the guide, the skills and Pinegrap AI's tool texts
module: agent_guide_store_recipes, agent_guide_workspace_recipes
---

## What are the job recipes?
- Sub-topics of the guide's store and workspace topics, read with `guide_read` as `<topic>/<name>`: `store/variant-product`, `store/product-fields`, `workspace/give-out-work`, `workspace/decisions-to-tasks`, `workspace/plan-for-people`, `workspace/own-plan`, `workspace/fill-screen` (PR #20426).
- Each has four sections: `ask` (what to ask the person first), `steps` (the tools in order with their fields), `card` (what the person sees), `limits` (what cannot be done).
- `includes/fn/agent_guide_store_recipes.php` and `agent_guide_workspace_recipes.php`, loaded by their topic files. The start topic names them, each area's only while its module is on.

## Why does the guide hold them, and not a skill alone?
- The Claude desktop app loads no skill from a connector (`claude-skills-over-mcp.md`). The skills `products` and `workspace-tasks` say the same and point at the recipe.

## Where does Pinegrap AI read them?
- `ws_ai_job_recipes()` (`includes/workspace/ai_job_recipes.php`): the same names, short texts with its own tools. Each is told in the description of the tool that ends the job (`propose_change`, `propose_bulk_change`, `read_my_plans`, `fill_screen`), so a request that is not given the tool does not carry it.
- A recipe of a kind the person may not change is left out (`ws_change_allowed()`). `ws_ai_tools()` calls it once, at its end.
- They say the order, what to ask and what cannot be done. Fields stay in the tool's own guide, never repeated there.

## Which roads differ between the two?
- A person's own plan: Pinegrap AI proposes a card (`own_plan`); over MCP `workspace.personal_plans.create` writes at once after the person's yes.
- One plan item over MCP is written at once too; several are one bulk card. An open screen's fields wait on a card over MCP and are written with the answer in the talk.

## What does the recipe say of many new variant products?
- One card, a bulk create with a row a set, never a card each; past `WS_BULK_SETS_MAX` sets, further bulk changes in the same call. Sets that are there: a change each. It said the opposite after bulk sets had landed, so an assistant proposed one card a product.
- The number is read from the constant; the fallback for a door without the Workspace loaded and the 100 variants a set are held to the code by the test. The short `changes` text of the propose tool names `variant_set` too.

## How is a recipe added or changed?
- In all three places: the guide, `ws_ai_job_recipes()`, a skill. `tests/agent_guide_job_recipes_test.php` fails when the two lists of names differ, a skill names no recipe, a named tool or field is not there, or a text passes a topic's size.
- A job that lands or gets a new limit changes its recipe in the same PR. The topic list is near its size (`pg_agent_guide_sizes()`), so a new title is short.

Related: docs/memory/api/agent-guide-engine.md, docs/memory/api/mcp-skills.md, docs/memory/designer/assistant-recipes.md, docs/memory/workspace/workspace-ai-step-size.md
