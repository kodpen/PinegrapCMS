---
name: picker-frame-hunt
description: Bug hunt of the framed picker on a site page in Edit mode: the dialog closed without a cancel event, the Close button under a theme rule, the frame size on a phone
module: editor
---

## What was fixed?
- A close request the browser sends without a cancel event (Chromium skips `cancel` when no click came since the last one: a second Esc, a phone's Back) closed the native `<dialog>` directly. `openFramed()` only listened for `cancel`, so `framed` stayed true: every later Page…, File… or Picture… resolved null at once until the page was reloaded. The dialog's `close` event now ends the opening too (`finish()` runs once).
- The page's own Close button was hidden with `hidden` only; a theme rule such as `button { display: inline-block }` outranks `[hidden]`, so it stayed over the picker's header. It is now also hidden inline (`display: none`).
- The dialog was sized `100vw` / `100vh`: under a desktop scrollbar, and on a phone below the browser's toolbar, where the picker's Select and Cancel row could be cut off. It is now stretched by `inset: 0` with `width` / `height: auto`.

## What read clean?
- Messages: origin, sending window (`frame.contentWindow`, `window.parent`) and the per-opening key are checked on both sides; `postMessage` targets the own origin; the key is in the fragment only.
- Rights: `picker_frame.php` asks `validate_user()`, `pg_editor_frame_kind()` and `pg_picker_access_verdict()` as `picker.php` does; `pg_picker_kind_open()` only bars channel kinds, which the frame never serves.
- The frame opens the kind of its own address, never the posted one. A pick is written as an address (`pickAddress()`, encoded) and the Link dialog's protocol goes to "other" through CKEditor's own `onChange`.
- Focus: the native dialog's close returns it to Page… / File… / Picture…; `writeUrl()` then focuses the URL field. Every text is `lang()` through `pg_editor_bridge_texts()` or `picker_frame.php`.

## How was it checked?
- Sandbox, Chromium, a site page with the `software[view_page_mode]=edit` cookie: `pgEditorPicker.file()` framed at 1440 and 390 px, the dialog the size of the viewport, Close hidden once ready, Esc closed it and it opened again; no console error.
- `tests/editor_bridge_js_test.php` runs the bridge on a small fake page (`editor_bridge_js_test_run_page()`).

## What is left?
- The page behind the dialog is not locked against scrolling; a scroll chained out of the frame can move it. Not changed.

Related: docs/memory/ui/site-editor-picker-frame.md, docs/memory/ui/picker-editor-bridge.md
