---
name: workflow-tables-data-list-phone
description: A table's card on the Data list under 576 px (RL8): tile, name and "⋯" on one line, the description in two lines, the muted rows · columns · place line, the card head
---

## What is a table's card on a phone?
- Under 576 px, for list `workspace_wtables` only: tile and name with the row's "⋯" at the line's end, the description under the name cut at two lines, one muted line `ws_wtable_list_card_meta()` ("2 rows · 8 columns · Mine", the place from `ws_wtable_list_where_text()`); no labels, the other cells hidden. 576-767 px keeps the driver's card.
- The row's "⋯": Download as Excel, Details (presses the driver's card Details, `data-ws-wt-details`), Delete table for the owner under a divider.
- Details closes the menu first (`pgUI.menu.hide()`, then the card's Details): the details sheet copies the row's cells, and a copy taken with the menu open kept it shown over the sheet, with no instance to close it (#16116). Outside tap, Esc and a row's choice close the menu as Bootstrap does. Its `<ul>` waits in a `<template>` until first pressed, so the browser search never matches its words.
- The card's head keeps Select all and Sort; the column picker and Details show from 576 px. The deleted view keeps the driver's card.
- Why: plan `workspace-rounder-look` step RL8, board L2 of `workspace-rounder-look-lists-drawing.md` (owner 2026-12-04).

## What pins it?
- `tests/workspace_wtable_list_test.php` (`test_ws_wtable_list_card_meta`, the own table's cells, the screen's wiring); the CSS block "The Data list's phone card" in `backend.src.css`.

Related: docs/memory/workspace/workflow-tables-data-list.md, docs/memory/ui/look-rounder-tokens.md, docs/memory/ui/list-table-phone.md
