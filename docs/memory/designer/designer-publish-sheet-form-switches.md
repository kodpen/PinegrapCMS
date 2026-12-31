---
name: designer-publish-sheet-form-switches
description: A form's "Include in translation" or "Use as a collection" turned and not saved is a change of the page it was turned on: ticked and named in the Publish sheet, held and saved with it
---

## Which page does a turned form switch belong to?
- The tab it was turned on: `_swTurnedOn` (last turn wins), beside `_swFormColl` and `_swTrField`, the switches not saved yet (`collection-switch.md`, `custom-form-translate-switch.md`). `_pgPageDirty(p)` answers yes for that page, so the tab's dot, the leave question, the hold and the Publish sheet ask one place.
- Before, only `isDirty()` knew of them, for the whole design: the editor said "not saved" while the Publish sheet listed no changed page, and nothing could be ticked.
- A switch whose tab is closed, or turned on a page the person may not write, belongs to the design: any save writes it.
- The collection switch of a form that is an open tab's own form is in that tab's form settings: that tab is the changed one, wherever it was turned.

## What does the Publish sheet say?
- The page comes ticked like any changed page. The row's second line names the switch: "Changed: the "Include in translation" switch of a form field." or "Changed: the "Use as a collection" switch of a form." (`switches` of the row, `_swTurnedNames()`), as nothing of it shows on the page or in "Compare".

## When is it saved?
- With its page. Unticked in the sheet, or on another tab when Save or Ctrl+S is pressed, the page is held (`designer-save-shortcut.md`) and its switches are not posted (`_sdFillFormSwitches()`): "Not saved" is true of them, and no answers start going to the translation service from a page that waits.
- The page is written with it, though its own layout did not change: the server's answer then counts it as published.

Tests: `tests/designer_publish_form_switch_test.php`.
