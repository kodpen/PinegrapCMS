---
name: workspace-notes-export
description: Notes leaving the Workspace as files (workspace_notes_export.php, notes_io.php): one note as Markdown or Word, a print page, "Export all" as a zip vault; what the tags and attachments become
---

## What leaves, and from where?
- `workspace_notes_export.php` (PR #528), for the person signed in and a workspace member: `?note=N` sends the note as `<title>.md` (`text/markdown`), `?note=N&print=1` draws a page that calls `window.print()`, `?all=1` sends `notes-<date>.zip`. A note the person may not view answers 404 (`ws_note_for(…, 'view')`). GET with the session, no state changes. `?note=N&docx=1` sends it as Word: `workspace-note-word-file.md`.
- Buttons: the note menu (`noteMenu()` in workspace.js: "Download as Markdown", "Download as Word", "Print"), a channel note card's "Download as Word", the bar's "⋯" ("Export all", Markdown only, no Word choice); the URL is `CFG.urls.notes_export`.

## What does a Markdown file hold?
- Built by `ws_note_export_markdown()` (`includes/workspace/notes_io.php`): a YAML front matter (`title` quoted by `ws_note_export_yaml()`, `created` and `updated` as ISO 8601 in the site's time zone, `author`, `source` = the channel the note was kept from when the reader may still read it, `shared_by` for a shared note, `pinegrap_note` = the note's id for a later import), a blank line, then the body as the note keeps it with LF endings.
- Tags are written out for a reader outside the workspace (`ws_note_export_tokens()`): a record the reader may open becomes `[label](absolute url)` (a link from the site root gets the scheme and host), one they may not see its generic label, a person, department or application `@name`; an unknown tag goes away. `::: Title` lines, checklists, tables and calculation fences stay as text — other apps show them as they are.
- The file name is the title with `\ / : * ? " < > |` turned into ` - ` (`ws_note_export_name()`, 80 characters, no dot or dash left at the end of the cut). The id is added when two titles collide, and to a Windows device name (`CON`, `NUL`, `COM1`…, also before a dot: `aux.backup`); then a count while still taken ("Plan (8)"): never two files of one name (PR #12613).
- `shared_by` is written for another person's note the reader holds, in a single download as in the zip (`ws_note_export_extra()`); a channel's note has none.

## What is in the zip?
- `ws_note_export_vault()` (ZipArchive; without the extension the screen says to export notes one by one): the person's own notes at the top, notes shared with them under `Shared/`, every note's files (its `Workspace/Notes/Note N` folder) under `attachments/<note id>/`,.
- The `[name](url)` links in the text point there (`ws_note_export_attachment_links()`; `../attachments/…` from `Shared/`); it opens as an Obsidian vault. The rows come from `ws_note_export_rows()`, not from `ws_notes_list()`, so the screen's 500-note cap (issue #511) does not cut an export.
- The route raises the time limit to 600 seconds and the attachments go in stored (`CM_STORE`): a large vault ran out of the default time (PR #12613).

## What if there is nothing to export?
- libzip writes no file for an archive without entries: `close()` deletes it. A person with no notes (none shared either) got a 0-byte `notes-<date>.zip` and warnings (issue #777, PR #1265). `ws_note_export_vault()` reads the rows first and answers "There are no notes to export." without opening a zip, treats a failed `close()` or a missing file as "The file could not be saved.", and `ws_notes_export_send()` shows an error page instead of streaming a file that is not there.

## What does the print page do?
- Its own HTML (no panel shell: nothing to hide at print time): title, a meta line (author, last changed by, date; `ws_note_export_print_meta()` names the application or Claude when its key saved last, as the note card does), the body from `ws_render_body()` with a stylesheet for chips, checklists, tables and code, a Print button, `window.print()` on load. Tests: `tests/workspace_notes_io_test.php`.
