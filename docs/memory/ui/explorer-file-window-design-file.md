---
name: explorer-file-window-design-file
description: The File Manager file window does what Edit Design File did alone: a design CSS file's Theme switch (locked for a system theme) and the head's editor button of the file's kind
---

## What does the file window add for a design file?
- For Designer and up, on a file whose record is a design file, `explorer_file_get` sends `design_tools` (`pg_explorer_design_file_tools()`, `includes/explorer/handle_file_window.php`): the Theme switch of a `.css` file and the editor of the file's kind. Anyone else, or a plain file, gets `null` and sees neither.
- Theme switch: under the Design File switch, label "Theme", hint "Check if Design File should be included on All Themes screen and in Theme preview" (Edit Design File's words). Checked as `files.theme` is stored; on and disabled for a system theme (a file with `system_theme_css_rules` rows, `pg_explorer_file_is_system_theme()`). Turning it makes the window unsaved.
- Editor button: one quiet button in the head's slot (`fileEditSlot()`), the old label for the kind: "Edit Theme" (system theme) or "Edit CSS" → `edit_theme_css.php`; "Edit JavaScript" → `edit_javascript.php`; "Edit JSON", "Edit TXT", "Edit SVG", "Edit XML" → `editor_edit_file.php` (`pg_explorer_design_file_editor()`). Its `send_to` is `view_folders.php?file=N&window=1`, so the editor's Cancel and Save and close come back to the window.
- The editors come back to the window too: their breadcrumb names the file and opens its window, Save and close and a copy (Duplicate) land in the window with the notice (`edit-design-file-retired.md`).
- With unsaved changes in the window the button does not leave: a toast says "Save or undo your changes before opening the editor."

## How is the Theme value saved?
- Save sends `theme` only when the switch is drawn and not locked. `pg_explorer_handle_file_save()` writes it (`pg_explorer_file_save_theme()`) as Edit Design File did: Designer and up, a stored design file, saved under a `.css` name, not a system theme. Otherwise the stored value stays.

## What did it already do as Edit Design File did?
- Name, folder, description, Design File and a text file's contents were the window's since FS1. Delete in the File Manager (`pg_explorer_handle_delete_files()`) already removes a file's `system_theme_css_rules` and `preview_styles` rows, the old screen's Delete rule.

## How is it tested?
- `tests/file_window_design_file_test.php`: the three helpers (pure, with a base address passed in), the handler's reading and writing, the window's markup and script.

Related: docs/memory/plans/file-screens-removal-jobs.md, docs/memory/ui/explorer-file-window-head.md, docs/memory/ui/explorer-file-window-svg-convert.md
