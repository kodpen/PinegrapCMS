---
name: save-shortcut-outside-form
description: Ctrl+S with a save bar outside its form (form="..."): how pgSaveShortcutButton() finds the button, View Source and a stock count, the screens the lookup reaches and leaves
---

## Why did Ctrl+S save nothing on View Source and on a stock count?
- `pgSaveShortcutButton()` (`backend.src.js`) read only the buttons inside the form. On `view_system_style_source.php` and `erp_stock_count.php` the save bar stands outside it and its buttons name it with `form="<id>"`: the key was caught and nothing was pressed.

## Which buttons does it read now?
- Those inside the form first, then the page's `button[form]` whose form this is. The order of choice is unchanged: `submitshortcut`, the mark `data-pg-save-shortcut`, `submit_save`, `submit_create`.
- A button inside a form that names another form is skipped.
- Only a named or marked save is ever pressed. A bar whose save shares its name with another action needs the mark on the save alone.

## How is a stock count built?
- Save the counts and Apply the count are both `erp_action`; only the first carries the mark, so the key never applies.
- The scan box takes the focus when the screen opens, and the key looks at the focused form first. The scan form and Cancel the count carry `disable_shortcut`, so the key goes on to the counted lines from there too.
- A code typed in the scan box and not yet sent is not added by the key; the page reloads as after a click on Save the counts.

## Which other screens have such buttons?
- Order Report and Visitor Report, a report not saved yet: Save in the head and Save & Run in the drawer are the same button (`submit_save`, same value). The one inside is read first, so nothing changed.
- Unnamed saves outside their form (ERP settings' template, Site Settings rows, Workspace settings cards) are not pressed: no mark. Mass Edit carries `disable_shortcut`.

Tests: `tests/save_shortcut_test.php` runs the lookup in Node.

Related: docs/memory/ui/panel-save-shortcut.md, docs/memory/ui/save-shortcut-screens-left.md, docs/memory/ui/save-bar-helper.md
