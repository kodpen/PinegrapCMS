---
name: workspace-task-labels-starter
description: The first six labels (BE3, #15203) offered while a channel and the team have none: when, to whom, the picker's chips, "Add all six", "Make labels" on the Board
---

## When is the first set offered?
- While the team and the channel hold no label at all, archived ones counted (`ws_label_starter_offered()`), and only to who may make a label in the channel (`can_channel`). After the first label the picker is today's.
- `ws_labels` (`ws_labels_panel_list()`) hands it over as `starter` (empty when not offered) with `empty` (no label at all).

## What is in the set?
- `ws_label_starter_set()`: Design (blue), Content (violet), Store (green), Customer (amber), Idea (teal), Problem (rose). Names go through `lang()` when `ws_labels` is read, so a label is made in the panel's language at that moment and is an ordinary channel label afterwards.

## What does the picker show?
- Drawer and card picker (`PGWsTaskLabels`), empty search: "No labels yet. Start with these:", a chip with a plus for each label still to make, then "Add all six" under a hairline. Who may not make labels sees "No labels yet." alone (`emptyLine()`).
- A chip makes its label with `ws_label_save` (scope `channel`) and ticks it on the task; "Add all six" makes the missing ones and ticks none.
- `makeStarter()` reads `ws_labels` afresh first and skips a name the channel holds, so a press after one that failed part way finishes the set; before, it sent the made ones again and the store refused them as taken. The set is kept while that picker stays open (`starterLeft()` drops the made names), so a chip leaves the set and the made label stands under "This channel".
- Phone: chips 32 px high.

## What does the Board show?
- "By label" with only "No label": the dashed "Make labels" button (tags icon, 150 by 120 px, `ws-cb-add-col-button`) beside it, once `starter` is offered (`PGWsTaskLabels.makeButton()`). It opens the set in a floating box under it; a made label closes the box and reads the board again, which draws its column.

## Where is it tested?
- `tests/workspace_label_starter_test.php` (the set, when offered, the chips left, the picker's line).

Related: docs/memory/workspace/workspace-task-labels-screens.md, docs/memory/workspace/workspace-board-ease-drawing.md
