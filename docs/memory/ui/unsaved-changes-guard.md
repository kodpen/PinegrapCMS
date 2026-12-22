---
name: unsaved-changes-guard
description: Which panel screens ask before being left with unsaved changes (every posted form; own guards of code fields, product, offer, layout, Translations), how each knows, submit traps
---

## Which panel screens ask before leaving with unsaved changes?
- Every screen with a posted form, through the shared keeper (`form-keeper.md`), and Site Settings while its pane is unsaved. The guards below cover what a posted form does not show:
- Every editable code field drawn by `pg_code_editor_attach()` (`includes/fn/editor.php`): theme CSS, JavaScript, design files, form list/item views, designer, dynamic, login and custom style forms, field and product group forms.
- The product create/edit screen (`assets/js/product_builder.js`).
- Their own guards: the offer editor (`offer_editor.js`), the layout editor (`edit_page_layout.php`), the File Manager's file window and the settings dialog.
- The Translations screen (`translations.js`): while a row is marked unsaved (`.pg-tr-row.pg-tr-dirty`), see `translations-screen-unsaved-rows.md`.
- The browser shows its own text (`e.preventDefault()` + `e.returnValue = ''` on `beforeunload`), so no `lang()` key. Added for the leave-without-a-word loss on Cancel, a menu link, Back, reload or closing the tab.

## How does a code field know it changed?
- The script `pg_code_editor_attach()` prints takes `editor.getValue()` right after `attach()` (CodeMirror may normalise line ends, so not the textarea) and asks while the value differs.
- Left out: read-only fields (no guard printed), fields with no `form` (the layout editor guards its own), fields inside `#pg_settings_modal` (the dialog tracks its own changes), and an editor no longer in `window.pgCodeEditors` (released by `pgReleaseEditors()`).

## How does the product screen know it changed?
- On ready (after the other ready handlers and `renderMatrix()`) it keeps `pbState()`: `$form.serializeArray()` (uploaded photos are hidden inputs) and `collectVariants()` + `collectAttributeMeta()`.
- Rich text fields are compared by their editor (`CKEDITOR.instances[id].checkDirty()`) and filtered out of the field list on both sides when compared, since the editor may arrive after the snapshot.

## Why is the submit heard through jQuery and checked late?
- The Ctrl+S fallback (`backend.src.js`) calls jQuery's `form.submit()`, which runs jQuery handlers but no native `submit` listener; so the guard binds `$(form).on('submit')` and keeps the event.
- `beforeunload` skips only when that event was not prevented (`isDefaultPrevented()`): read then, every submit handler has run. A save the product screen refused (blank name or SKU) still asks.
