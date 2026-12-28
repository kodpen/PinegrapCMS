---
name: pinegrap-ai-parity-two-way
description: The parity register both ways: each Pinegrap AI tool, change kind, write route and Workspace screen action names what gives the other side the same, over MCP too, or why not
---

## What does the register say in each direction?
- Pinegrap AI against Claude's routes: `ws_ai_parity_writes()` (`includes/workspace/ai_parity_writes.php`), every write route of a given family, one row each (`pinegrap-ai-parity-writes.md`).
- Claude against Pinegrap AI: `ws_ai_parity_tools()` and `ws_ai_parity_kinds()` (`includes/workspace/ai_parity_claude.php`), each tool and each kind of `ws_change_types()` => the route that gives Claude the same. A kind with no route of its own names `workspace.changes.propose`.
- Over MCP: `ws_ai_parity_off_mcp()`, only the routes that are no tool, each with its reason; every other write route is a tool (`ws_ai_parity_mcp_of()`). A route that a tool or a kind names is checked too, a GET as well.
- The screen: `ws_ai_parity_screen_actions()`, the writing `ws_*` cases of `actions.php` that no kind and no route reaches. Kept by hand: the test checks that each row's case is there, not that a new case has a row.

## What may a row say?
- A route or a tool; `owed:<what a person would miss>` where the side has nothing; `left_out:<file under docs/memory>` where it is kept out on purpose. In the MCP list the reason's file stands alone.
- A row says what is true in the code. It never says how to reach something.
- The owed rows together: `grep -n "'owed:" pinegrap/includes/workspace/ai_parity_*.php`.
- An owed row is work for the architect to plan or to leave out with a reason; a row of which only a small part is there (a channel's topic alone) is owed and says so. A tool that lacks one field of its route still stands: `mail_state` sets no priority.

## What does a new route, tool or kind need?
- One line in one list. The test prints the line and the list it goes into. A `_post` twin needs none: it stands with its route.
- A row left behind (the route is gone, or became an MCP tool) fails too.
- A test run has no tables, so `ws_change_types()` drops kinds there; the test also reads the leave card's classes and each kind written as `'label'` then `'right'` in the module's files. Six kinds are in no leave class: translation, record_translation, review_date, record_review_date, redirect and what a later file adds.

## Which kinds may an application not propose?
- `user`, `setting` and `maintenance_page` (the security list of `plans/assistant-reach-settings.md`), `own_status` and `own_quiet_hours` (their own routes): `ws_proposal_closed_change()`.
- The text of the propose routes names every other kind this site has: `{kinds}` in the `changes` parameter's description is filled from `ws_change_types()` when the text is read (`api_param_said()`, `ws_api_change_kinds_text()`); every request declares the routes before the owner is known, so not then.
- `tests/change_kinds_text_test.php` holds that no reader sees the placeholder and that the tool fits its size with every kind. `propose_change` builds its list in `ws_ai_changes_guide()`.

Related: pinegrap-ai-parity-register.md, pinegrap-ai-parity-writes.md, docs/memory/api/api-mcp-no-tool-routes.md
