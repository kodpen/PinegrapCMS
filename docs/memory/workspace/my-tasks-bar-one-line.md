---
name: my-tasks-bar-one-line
description: The widths of My Tasks' bar from 576 px: when its six views turn into a select, why the search has a 6rem basis, when the bar may take a second row (large text)
---

## When does My Tasks' bar stand on one line?
- At 100 % text at every window width, with the menu open too. A 1440 px window with the menu open gives the bar 1160 px; the six views with their counts, "Filter", the search and List or Board need up to 1253 px there (French; Turkish 1199, English 1131), so it used to wrap.
- The search has a basis of 6rem and grows to 230 px, so the browser wraps only when even the short search does not fit. A 230 px basis wraps first: a wrapping flex line counts the basis, never what an item could shrink to.

## When are the views a select?
- A bar of 72rem or less; 84rem or less while the Agent channels switch is shown (it needs 150 to 205 px more). In rem, so a larger browser text turns them into the select at a wider bar.
- The other Workspace screens keep the shared 1000 px (`ui/workspace-screen-bar.md`).

## May it take a second row?
- Yes, at a large text (150 % and up on a narrow bar): the shared rule's `nowrap` squeezed the select to 22 px and "Filter" to 9 px at 200 %.
- Under 576 px it is always one row (`workspace-rounder-look-lists-rest.md`); its search may shrink to 4rem, so "⋯" stays inside the bar at 200 %.

## Where is it, and what pins it?
- `backend.src.css`, the `.ws-bar-tasks` block beside "My Tasks in the rounder look"; `tests/workspace_rounder_lists_test.php`.

Related: docs/memory/ui/workspace-screen-bar.md, docs/memory/workspace/workspace-rounder-look-lists-rest.md
