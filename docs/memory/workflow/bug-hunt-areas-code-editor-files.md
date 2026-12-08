---
name: bug-hunt-areas-code-editor-files
description: Bug hunt of Edit JS and editor_edit_file.php (2026-12-08): non-UTF-8 file emptied by Save, code over post_max_size lost, send_to array fatal, leading line break dropped; what read clean
module: files
---

## What did the hunt fix?
- A file whose text is not UTF-8 (a .js saved as Windows-1254) opened as an empty editor, because `h()` returns '' for such bytes; Save then wrote the empty text over the file.
- Now `pg_design_file_text_editable()` (`includes/fn/files.php`) is checked: the screen shows "The text of this file is not saved as UTF-8, so it is not shown here and cannot be saved from this screen." and Save or Duplicate only opens the screen again, writing nothing. Same rule as the File Manager's Edit File window (`ui/explorer-file-window-encoding.md`).
- Code over `post_max_size` arrived as an empty body and the screen was drawn again with the file as it was, with no message: the typed code was lost. Both screens call `pg_upload_refuse_discarded_body()` right after `init.php` (413 page, `platform/upload-limits-and-empty-post.md`).
- `send_to` sent as an array ended in a fatal error (`h()` on opening, `urlencode()` on Save after the file was written). `pg_request_single_values(array('send_to'))` drops it.
- The HTML parser drops one line break right after `<textarea>`, so a file starting with an empty line lost it on every Save. A `"\n"` is printed after the tag.
- Test: `tests/code_editor_files_test.php`.

## What was read clean?
- The id gate (array id, deleted row, name with `/`, `\`, null byte, a non-text extension): 404 before anything is read (`tests/panel_id_gate_test.php`).
- Save and Duplicate write to the stored name, never the posted `name`, so a different extension or a path cannot be posted; Duplicate keeps the stored file's extension.
- Roles: Designer area access (designer or administrator); the token is checked on every POST; a write that fails keeps the old file and the typed code (`platform/file-write-keeps-old.md`).
- Content: written byte for byte (`pg_file_write_whole()`); escaped only where printed into the textarea.

## What was left, and why?
- A browser sends a textarea's line breaks as CRLF (HTML form rules), so a file with LF endings is saved with CRLF. Browsers run JavaScript and read JSON, SVG and XML the same either way; converting back would change files written with CRLF on purpose. Left as is.
