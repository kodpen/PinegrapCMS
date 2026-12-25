---
name: assistant-actions-steps-claude
description: Plan assistant-actions, steps AA18-AA21: what a Claude desktop connection may do and says it cannot, the guide and skills, the tools only Pinegrap AI has, steps for the register's owed rows
---

## AA18 (S): what a Claude connection may do
- First act: connect the Claude desktop app to a sandbox with each consent preset and list the tools each gets. The owner's test connection had no tasks permission, though `api/api-oauth-consent-presets.md` gives it to every preset: find why and fix it.
- Owner (2026-10-24) stays: a preset ticks no record write beside the Workspace and tasks. So from the desktop app a task and a plan are written at once, and a product or another record arrives as a card the person applies; who wants more ticks it on the consent screen.
- The consent screen says this in a sentence under each preset. A connection made before a permission existed never gains it silently: the person connects again.
- A tool a connection lacks is not silent: `tools_find` and the guide answer which permission it needs and where it is ticked.
- A card proposed over MCP names where the person finds it (the link in the route's answer).

## AA19 (M): the guide and the skills say it
- The guide (`guide_read`, `includes/fn/agent_guide_*.php`) gets the jobs of this plan as recipes: a variant product in one proposal, a product's every field, work given out as one card, decisions made tasks, a plan for people, a person's own plan, a screen filled.
- The `products` skill and a new `workspace-tasks` skill (`includes/mcp/skills/`) say the same. The desktop app loads no skill from a connector (`api/claude-skills-over-mcp.md`), so nothing lives in a skill alone.
- Pinegrap AI's tool texts say the same recipes; a test holds the two lists of recipe names equal.

## AA20 (M): the tools only Pinegrap AI has
- Routes, each an MCP tool: one search across records (`search_records`), a panel screen found by words (`find_screen`), a post's homes and a drafted post (`find_post_homes`, `draft_post`).
- A message pinned, edited or deleted by its writer, where the route is missing.
- The routes kept off MCP with no reason written become tools: a task note changed or deleted, a board import, a note deleted.
- Not here: pictures and video (an OAuth connection gets no tool that makes a cost), the Studio's tools.

## AA21 (S, the architect's): steps for the register's owed rows
- From AA2's register: each row marked owed becomes a step here or a `left_out` line with its reason.
- Already known: a menu deleted, a page made outside a design, a form's definition made or changed (no route); a task moved or placed, a meeting note's actions brought over, time invoiced (the screen's actions `ws_task_move`, `ws_task_place`, `ws_meeting_transfer`, `ws_task_time_invoice`, neither assistant).
- `left_out` for good: emptying a bin (`ws_task_purge`), and whatever the security list holds.

## What do the four share?
- An MCP tool's name is its route's id with `_` for every other character; `php tools/check_api_schema.php` after any route.
- `api/api-settings-no-endpoint.md` stays: no route writes a setting of the security list.
- Memory: `api/api-oauth-consent-presets.md`, `api/api-mcp-server.md`, `api/api-mcp-no-tool-routes.md`.

Related: docs/memory/plans/assistant-actions.md, docs/memory/api/api-oauth-consent-presets.md
