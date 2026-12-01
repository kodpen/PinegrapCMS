---
name: explorer-new-file-name
description: File Manager New File, Document, Spreadsheet, Image, Presentation ask the name in a small window first (#12606, #12793): the window, the explorer_new_name check, a taken name refused
---

## What does the owner want?
- Owner (2026-12-01): "Ad sorulsun". Before "New Document", "New Spreadsheet" or "New Image" makes a file, a small window asks its name, filled with the present default; the folder stays the one that is open; Cancel makes nothing; the extension is not typed; a name already taken is said in the window.
- New File asks in the same window since #12793, kind `txt` (`ui/explorer-new-menu.md`).
- Why: each entry used to make `Yeni_belge.docx`, `Yeni_tablo.xlsx` or `Yeni_Gorsel.png` straight away; in a public folder the unnamed draft was at a public address from that moment.

## What does the window look like?
- `#new_file_modal` in `view_folders.php`, a centred dialog drawn from the Design examples "Confirm with its effects, undone by History" pattern: icon tile (`pg-tone-content`, the kind's icon), the entry's Title Case name as title, "It is made in the {folder} folder." under it, the "File name" field with the extension as `.pg-input-end`, the refusal as `.pg-field-help.pg-field-error` with `aria-invalid`, Cancel (`pg-button-quiet`) and Create (the one `pg-button-fill`) under a border.
- The field opens selected on the default; Enter is Create. Cancel, Escape and the backdrop make nothing.

## What does the server do?
- `explorer_new_name` (folder_id, kind docx / xlsx / png, optional name) → `pg_explorer_handle_new_name()` in `includes/explorer/handle_items.php`; it writes nothing (page cache "clean" list) and asks the create's folder rule (may edit, not in the bin).
- No name: the default (`pg_explorer_new_kind_default()`: "New document.docx", "New spreadsheet.xlsx", "New image.png" in the person's language) made unique by `get_unique_name()`, answered without its extension, so the second one opens on `Yeni_belge[1]`.
- A name: `pg_explorer_new_name_check()`: `pg_explorer_new_kind_file_name()` adds the extension (a typed copy of it is not doubled), `prepare_file_name()`, the upload rule, then `check_name_availability()`; a taken name answers "That name is already in use. Please choose a different name.", the rename's sentence.
- File names are addresses (one files directory), so "taken" means any file or page of the site has the name, not only one in the open folder.

## What happens after Create?
- Document or spreadsheet: `explorer_create_office` with `name`, which checks it again and refuses a taken name instead of numbering it; then the file window opens as before (`platform/office-new-files.md`).
- Presentation: kind `presentation` (extension pptx since CP3b, #12794); the name is the title, empty is "Untitled presentation", a taken name is not refused (`image-editor-new-presentation.md`).
- Image: the editor opens on the blank canvas with `fileName` and `save.name` set to the name; its save (`pg_image_editor_save_canvas()`) still numbers the name if someone took it in the meantime.
- The folder is `createFileFolderId()`: the open folder, the top folder in the flat views.

## How is it tested?
- `tests/explorer_new_file_name_test.php`: the typed name to file name, the defaults, the doors and the window's markup and calls. The screen was checked on a sandbox at 1440 and 390 px, light and dark (PR #12649).

Related: docs/memory/platform/office-new-files.md, docs/memory/ui/image-editor-artboard.md, docs/memory/ui/explorer-tour-texts.md
