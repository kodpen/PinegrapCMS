---
name: workspace-document-note
description: Plan (owner 2026-12-04): a document written in a channel is a note; Insert's "Document" opens the note window with "Save as a note" or "Send as Word"; a note downloads as a Word file; steps DN1-DN3
---

## What is asked?
- Owner (2026-12-04, `workflow/decisions-made-workspace-56.md`): a document is saved at once like a note, or the person picks "Send as Word".
- Today the paperclip's "New document" posts an empty .docx edited in its preview (`platform/office-new-files.md`), while "Write a note" writes the channel's note, kept in place with versions (`workspace/channel-notes-written.md`). A note leaves as Markdown or a print page only (`workspace/workspace-notes-export.md`).
- It brings Note to Word before the launch (`platform/office-direction.md`). Word to Note is not part of it.

## What binds every step?
- The drawing decides, every numbered line: `workspace/channel-document-drawing.md` (B1 to B3).
- The Word file is written by the product's own code, no library and no outside service (`platform/office-files-scope.md`). The file it writes opens in the product's own Word preview and in Word without a repair question.
- The writer reads the note as the Markdown export does: for the reader, with tags written out by `ws_note_export_tokens()` and only what the reader may see.
- A note is never changed by an export. A Word file posted before, and one uploaded, open and are edited as today.
- No schema. Every new sentence through `lang()` with its Turkish (`tools/tr_add.php`). Each screen step opens its screen at 1440 and 390 px, light and dark.

## Which steps?
- DN1 (M, `free`) A note as a Word file: board B3 and B2 line 2. No channel screen.
  - A new module `includes/fn/note_docx.php` (`pg_note_docx_bytes()`, `pg_note_docx_name()`, named in a memory file's `module:`): the parts of B3, a file name by the rules of `ws_note_export_name()` with `.docx`.
  - `workspace_notes_export.php?note=N&docx=1` sends it, with the route's rights; the note menu's "Download as Word" on My notes.
  - Test: each part of B3 read back with the product's own reader (`pg_office_docx_*`); a note the reader may not view; a name that collides.
  - Screen check: the menu line on My notes.

- DN2 (M, `free`) Insert's "Document": board B1. After DN1, landed as #13253.
  - The item in the Insert menu; the note window's foot with the split button; "Send as Word" through a new action that builds the file with DN1 and posts it as a file message with the channel's upload checks.
  - The paperclip's "Write a note" stays until OT4 of plan `workspace-one-table` takes it away.
  - Screen check: both choices, a refusal, a phone.

- DN3 (S, `free` after DN2) "Send as Word" and "Download as Word" in the note card's menu: board B2, lines 1 and 4. After DN2.
  - Closes the plan: what lasts goes into `workspace/workspace-notes-export.md`, `workspace/channel-notes-written.md` and `platform/office-direction.md`; the `[NEW]` line in its body; the drawing file stays, this file is deleted.

## Who builds it?
- One PR a step. The holder, the architect, marks lines `free`.

## What is left out?
- A Word file opened as a note, a canvas as a .pptx, the family's one "New" menu: after the launch, as decided on 2026-11-28.
- A PDF export; a Word choice in "Export all"; a template or a letterhead for the file.

Related: docs/memory/workspace/channel-document-drawing.md, docs/memory/workflow/decisions-made-workspace-56.md, docs/memory/plans/workspace-one-table.md
