---
name: design-file-edit-screens-layout
description: Edit CSS, Edit JS and the design file text editor (edit_theme_css.php, edit_javascript.php, editor_edit_file.php) on the wide edit layout: code card, Summary rows, save bar
---

## How are the three screens laid out?
- One build: `pg_design_file_form_layout()` and `pg_design_file_form_summary_card()` (`includes/forms/design_file_form.php`, loaded after the designer gate). The Code card (the `#code` editor, its `<label for="code">` kept for the editor's name) in the form column, the Summary in the status column, Save & Return, Save and Duplicate in the shared sticky save bar.
- The text editor (JS, JSON, TXT, SVG, XML) also puts the file name in the screen toolbar.

## Which Summary rows does each show?
- All: File Name, Folder, File Size (only when the file is on the disk; a missing file shows the note and no size), Access, Last Modified (relative time and user, when a timestamp is stored).
- Edit CSS adds Theme (Yes/No); Edit JS has none, a JS file is never a theme. The text editor adds Type (the extension).

## What stays in the screens?
- The design-file gate query is unchanged (`panel_id_gate_test.php` matches it); the text editor's gate also takes a plain name and text formats only, and sets the editor language per extension.
- The folder name and the last change come from a second `db_item()` in the GET branch, so the `db_q` count stays 2 (`db_q_pages_regions_test.php`).
- The back URL, the kept typed code, the POST (save, save and return, duplicate; Edit CSS also reload_theme). Edit CSS keeps its breadcrumb from `from`.

## Which tests cover them?
- `tests/edit_theme_css_layout_test.php`, `tests/edit_javascript_layout_test.php`, `tests/editor_edit_file_layout_test.php`.

Related: docs/memory/ui/editor-edit-file-save-guards.md
