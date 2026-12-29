---
name: assistants-pane-steps
description: Steps AP1-AP9 of the plan assistants-pane: the five groups, the one list, the Add window, the permission row and window, Do not touch, what runs by itself, the dashboard strip, the close-out
---

## Which steps?
- AP1 (M) (`includes/workspace/assistants_fold.php`, `includes/settings/workspace_assistants.php`, `includes/settings/registry.php`): the five groups and their labels, the rows in the new order, every old anchor mapped, the Site keeper's row listed for the settings search. Screen check.
- AP2 (M) after AP1 (`includes/workspace/agents_settings.php` and the rows' own files): the one list. Pinegrap AI, Claude, each model assistant, each agent and each MCP server that answers by a name are one row each; a row's "Edit" opens what its own row held. One "Try" a row runs the test of its kind. Screen check.
- AP3 (M) after AP2: the Add window of `assistants-pane-screen.md`. An agent's application and key are made in it; the deep links open it on their card; the channel settings' button says what it does there, puts an agent that exists into the channel. Screen check.
- AP4 (M) after AP2: the row "Permissions" with the access tiles of `assistants-pane-permissions.md`, read from the scopes of today by one pure function with tests. Screen check.
- AP5 (M) after AP4: the permission window. Its four stops write through the writers of today; a widened permission is saved the way Application Access's Permissions tab saves one; "Works only on what it is asked" under that one name on both screens. Screen check.
- AP6 (S) after AP5: the row "Do not touch". The site's list moves here; a flow box's and a keeper duty's own lists show under it and can only add. Screen check.
- AP7 (S) after AP1: the group "Runs by itself". The keeper's row in its four states (not set up, running, paused, not offered); Claude's drawer loses the digest's second showing, the Daily digest row says it once. Screen check.
- AP8 (S) (`includes/dashboard/v2/page_greeting.php`): the keeper's strip at the foot of the greeting card. Screen check, and the dashboard's speed as its last check.
- AP9 (S) after all: the close-out. What was built goes to `ui/` and `workspace/`, the decisions stay in their part, this plan's files are deleted.

## What does every step keep?
- The screen follows `assistants-pane-screen.md`, `assistants-pane-permissions.md` and `ui/screen-composition-rules.md`. A part comes from the Design examples screen; a part built for the first time joins it in the same PR.
- Texts through `lang()` and `php tools/tr_add.php`; the Turkish labels are the ones the two screen files give.
- Tests of the pure functions; `php tools/test.php workspace`, `check_look.php`, `check_bs6.php --strict`.
- The pane is one screen: AP1 to AP7 touch its files one after another, never two at once.
- A part of today's pane has its place in `assistants-pane-parts.md`; one the map misses is asked of the architect. A line of `assistants-pane-true.md` the step builds gets its test, named in the PR body.
