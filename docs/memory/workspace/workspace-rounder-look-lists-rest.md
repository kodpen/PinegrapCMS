---
name: workspace-rounder-look-lists-rest
description: The rounder look on My tasks, the flows list and the Decision Timeline (RL12, boards T4 and T5): .pg-round, the phone row, "⋯" with "Filter" and the views, one "new" on an empty flows list
---

## What does RL12 change?
- Boards T4 and T5 of `workspace-rounder-look-rest-drawing-2.md` (plan `plans/workspace-rounder-look.md`): only the look and the layout of the three screens; every filter, view and button does what it did.
- It reuses RL8's parts unchanged (`ui/look-rounder-tokens.md`): `.ws-bar-list`, `.pg-icon-button-fill`, the "⋯" wrap `.ws-more`.

## How does My tasks' bar look?
- `startTasks()` in `assets/js/workspace.js`: the frame and the list card take `.pg-round`; the bar is `ws-bar ws-bar-list ws-bar-tasks`. From 576 px: the worded "New task" pill, the views, "Filter", the search, List or Board.
- Under 576 px one row: the round filled "New task", the search on the free width, List or Board (`.ws-mt-layout`, order 2), "⋯". The views and the filter's button are hidden there (`.ws-bar-tasks > .ws-bar-views, > .ws-bar-filter`).
- "⋯" (`tasksBarMore()`, a `ctxMenu()`): "Filter" with the count of what is set (the filter button's `aria-label`), left out in My time; then the views under their heading, the shown one ticked, picked through `pickScope()` as the bar's views are.
- "Filter" in "⋯" clicks the hidden filter button and moves its box under "⋯" (`filterUnder()`): `barFilter()` is shared by other screens and stays unchanged. The Agent channels toggle stays a `phone` part, in that box.
- The add line's field (`.ws-mt-add-field`) is a pill inside `.pg-round`.

## How does the flows list's bar look?
- `newFlowButton()` in `assets/js/workspace_flow.js`: from 576 px "New flow" and "Quick setup" as pills; under it the round filled "New flow" and "⋯" (`quickMenu()`, a look menu) with "Quick setup" at the bar's end.
- The bar and the list take `.pg-round` only while the list is shown (`listing()`); an open flow's bar keeps the editor's look.
- An empty list hides both "New flow" (`.wsf-bar-new`, `drawFlowsNone()`): the empty card's button is the filled pill, the one "new" on the screen. "Quick setup" stays in the bar.
- The chips' track keeps `--pg-radius-card` when it wraps on a phone, so two lines of pills are not one oval.

## How does the Decision Timeline's bar look?
- `startTimeline()`: the frame and the list take `.pg-round`; the bar is `ws-bar ws-bar-list ws-bar-tl`. Under 576 px the search takes the free width and "Filter" follows it (order 2) as a round icon button of `--pg-icon-button-touch`, a pill while it shows a count.
- A decision's card (`.ws-tl-card`) reads `--pg-radius-card`; its count line and its cards stay as they were.

## What pins it?
- `tests/workspace_rounder_lists_test.php`. The bars keep the literals older tests pin (`el('nav', 'pg-toolbar ws-bar')`, `quickButton(BAR_QUIET)`); the list classes are added after.

Related: docs/memory/workspace/workspace-rounder-look-rest-drawing-2.md, docs/memory/ui/look-rounder-tokens.md, docs/memory/ui/workspace-screen-bar.md, docs/memory/workspace/workspace-flows-list.md
