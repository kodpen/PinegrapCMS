---
name: settings-assistants-groups
description: Site Settings › Assistants and agents in five groups (Who works, What they may do, Runs by itself, Tools and output, Use): which row stands where, one row open over all groups, old anchors
---

## In which groups do the pane's rows stand?
- Who works: Claude, Pinegrap AI, Workspace agents.
- What they may do: Changes without asking, Content rules.
- Runs by itself: Site keeper, Daily digest, Assistant jobs in flows.
- Tools and output: MCP servers, Voice, Canvas templates.
- Use: Use by person.
- One place says it: `ws_assistants_fold_groups()` (`includes/workspace/assistants_fold.php`); `ws_assistants_fold_order()` is read from it. A group with no row for the reader draws no label.
- Why: owner (2026-12-28), one list of eleven rows said the same thing in several ways and the Site keeper was not found on it.

Related: docs/memory/ui/settings-fold-rows.md, docs/memory/ui/settings-pane-later-parts.md
