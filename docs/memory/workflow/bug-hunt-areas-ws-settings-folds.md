---
name: bug-hunt-areas-ws-settings-folds
description: Bug hunt of the folded rows of Site Settings › Team and working hours, Assistants and agents and Channels (2026-12-08): the MCP row's fault fixed, what was read clean, what was left
---

## What was read?
- `includes/workspace/team_fold.php`, `assistants_fold.php`, `channels_fold.php`, `includes/settings/fold.php`, the three panes that build the rows (`includes/settings/workspace_team.php`, `workspace_assistants.php`, `workspace_channels.php`) and their tests.
- Each row's line, pill and attention against what its card lists: the templates' count (built-in and archived), GitHub's count, the link previews' demo pill, the calls' relay, the canvas templates, the agents' waiting count, the calendar's days off (left-out feed days not counted) and failed addresses.
- `ws_team_fold_days_text()` over every mask, `ws_team_fold_hours()` with a comma, a team member's line against the week.

## What was fixed?
- MCP servers: a server with no tool on wears the amber "No tool on" in the list and is sorted first as needing something (`ws_assistants_list_asks()`), but the folded row said only "2 servers" with no pill and did not open first. Now `ws_assistants_fold_facts_mcp()` counts `no_tool`, the line adds "· 1 with no tool on", the pill is "No tool on" (amber) after Cannot be reached and Sign-in needed, and the row asks for attention. Test: `tests/settings_assistants_fold_test.php`.

## What was left, and why?
- A server never connected (`not_connected`) is gray in the list ("nothing failed") but counts as "asks for a sign-in" with attention in the row; a new OAuth server does need its sign-in, so it was left.
- A week across Sunday reads "Monday, Friday to Sunday": the days run Monday first, as the day buttons do; not a fault.
- "{var:1} asks for a sign-in" reads "2 asks" in English; wording only.

Related: docs/memory/ui/settings-fold-rows.md, docs/memory/ui/settings-team.md, docs/memory/ui/settings-channels.md, docs/memory/workflow/bug-hunt.md
