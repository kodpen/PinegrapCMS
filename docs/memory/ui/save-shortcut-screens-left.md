---
name: save-shortcut-screens-left
description: Panel save bars Ctrl+S did not find (Edit and Add Submitted Form, New quote link, Create File, expense categories, Theme Designer), the check that finds them, and the screens left
---

## Why did Ctrl+S save nothing on Edit Submitted Form?
- `pgSaveShortcutButton()` (`backend.src.js`) looks inside the form for `data-pg-save-shortcut`, then `submit_save`, then `submit_create`. The screen's buttons are named after the record's state (`save_button`, `save_for_later_button`, `complete_button`, `incomplete_button`), so the key was caught and nothing was pressed.
- The mark now sits on Save (complete record) or Save for Later (incomplete one): the key saves and never changes the state. Add Submitted Form marks Save for Later, the first button, which Return pressed already.
- The same mark went on the one save of Add Cart Quote, Create File and ERP expense categories, and on Theme Designer's Save (it shares `submit_button` with Duplicate).

## How is such a screen found?
- `tests/save_shortcut_test.php`, `test_save_shortcut_reaches_every_save_bar()`: every root screen, `includes/forms` and `includes/templates` file whose save bar has a Save or Create button must hold a button the key finds. A new screen fails there until its save is named or marked.

## Which screens are left?
- Edit System Style's source (`view_system_style_source.php`) and a stock count (`erp_stock_count.php`): their buttons sit outside the form (`form="…"`), and the lookup reads only the buttons inside it. A mark does not help; the lookup would have to read the form's own `elements`.
- ERP export: its button makes a download. Mass Edit carries `disable_shortcut` on purpose.
- Settings cards with a Save of their own and no save bar (ERP settings, Connected accounts, Marketplace settings, Translations): not screens with one form, not covered by the test.

Related: docs/memory/ui/panel-save-shortcut.md, docs/memory/ui/save-bar-helper.md, docs/memory/ui/submitted-form-edit-look.md
