---
name: settings-assistants-groups
description: Site Settings › Assistants and agents in five groups (Who works, What they may do, Runs by itself, Tools and output, Use): which row stands where, one row open over all groups, old anchors
---

## In which groups do the pane's rows stand?
- Who works: Assistants and agents, the one list (`ui/settings-assistants-list.md`).
- What they may do: Permissions (`ui/settings-assistants-permissions.md`), Do not touch (`workspace/workspace-flows-assist-do-not-touch.md`), Content rules.
- Runs by itself: Site keeper, Daily digest, Assistant jobs in flows.
- Tools and output: MCP servers, Voice, Canvas templates.
- Use: Use by person.
- One place says it: `ws_assistants_fold_groups()` (`includes/workspace/assistants_fold.php`); `ws_assistants_fold_order()` is read from it. A group with no row for the reader draws no label. An administrator sees eleven rows, the Site keeper also where it is not offered (`ui/settings-keeper-row.md`).
- The label is a `<div class="pg-group-label">`, never a heading, label or legend: `pg_settings_card_labels()` would hand its words to the card before it in the search index.
- The labels' Turkish needed keys of their own: "What they may do" (guests, one person) and "Use" (a button) already mean something else, so the panel's English says "What they are allowed to do" and "Usage".
- Why: owner (2026-12-28), one list of eleven rows said the same thing in several ways and the Site keeper was not found on it.

## Which row is open?
- One over all the groups. Server: `pg_settings_fold_groups()` (`includes/settings/fold.php`) picks it with `pg_settings_fold_pick()` over every row and passes it to each group's `pg_settings_fold($rows, $open)`. Browser: `pgSettingsFoldOpen()` folds the rows of the other lists in the same `.pg-set-fold-groups`.
- A pane without groups keeps its single list. A second pane that needs groups calls the same function.

## What does the search and an old link find?
- The registry's `sections` and `keywords` of `workspace_assistants` hold every row in the drawn order, the Site keeper too. The ids `pgset-ws-*` did not change; `pgset-ws-claude` and `pgset-ws-ai` are drawers of the list now, and every old anchor and `pgset-ws-agent-<id>` lands there.
- Test: `tests/settings_assistants_groups_test.php`.

Related: docs/memory/ui/settings-assistants-rules.md, docs/memory/ui/settings-fold-rows.md, docs/memory/ui/settings-pane-later-parts.md
