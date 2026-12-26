---
name: widget-settings-two-windows
description: A system widget's settings changed in two Page Design Studio windows: every row reads the stored settings, changes its own value or list entry and writes; what the form binding clears (#21581)
---

## How is a widget setting written?
- `_patchSysCfg(sid, mutate)` in `style_designer.src.js`: `get`, the change on what is stored, then `update_config` with the whole settings. It is the only sender of `update_config`; a new row writes through it and never sends the settings its window holds. The same widget may stand on a page open in another window (the page lock does not stop that), which saved since.
- When what is stored was changed elsewhere, the panel and the canvas are drawn again after the save, so the rows shown are the rows stored.

## And a setting that is a list?
- `mutate` changes one entry of the stored list, never writes the list read off the panel.
- Ticks (sort options, calendars, a recent comments list's pages): `_swListSwitched()`. The panel's order; an entry without a box goes when this window had read it, stays when it is newer; a full list takes no other.
- Rows (form list filters, a Data widget's conditions): `_swRowsChanged()`. The row is looked for as this window read it, then at its place while the count is the same and it is about the same field. Only the changed part is written. A row deleted elsewhere is not deleted twice; a change typed into it adds it again.

## What does another form clear?
- `_swFormBound()`: `detail_page_id` alone (a detail page belongs to one form), and only when the stored form is another one. The layout is rebuilt from the new form's fields, as before.

## Why does a Data widget ask for its tables again?
- Each write is fitted to the columns the window knows (`_sdDataViewFit()`), so a column opened to the site since was dropped with the condition on it. `_sdDataViewNamesNewer()` finds such a column in the stored settings and the tables are read again before the write (`opts.before` of `_patchSysCfg()`).

## What was lost before?
- Tried with two windows on two pages of one design (2026-12-26): the form binding put every older setting back; a tick or a filter put the whole older list back; a condition's change or delete hit the row that had taken its place. Every other control kept what the other window saved.
- Undo of a layout step that also changed settings (a Data widget's other table, the comments look) still writes its own few keys back as they were.

Tests: `tests/widget_settings_two_windows_test.php`.

Related: docs/memory/designer/design-base-version.md, docs/memory/designer/data-view-widget-panel.md
