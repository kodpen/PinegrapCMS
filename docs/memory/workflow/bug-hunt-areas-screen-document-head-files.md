---
name: bug-hunt-areas-screen-document-head-files
description: Hunt of screen-document-head-files (bug-hunt-areas-11, 2026-11-29): Artifact Canvas, file window, Quick Look, a channel's Preview under the document head; what it fixed, what read clean
---

## What was the area?
- `screen-document-head-files` of `bug-hunt-areas-11.md` (DH4 to DH6): the Artifact Canvas's head, the File Manager file window for each kind of file, Quick Look, a channel's Preview. Held against `ui/document-head-drawing/head.html` and `ui/document-head.md`.
- Opened on a sandbox at 1,440 and 390 px, light and dark: the file window on a .docx with a 100-character name, an .xlsx, a .pptx, an empty .txt, a .md, a PNG (slot in the phone's menu), an SVG, an MP4; Quick Look on the same; a channel's Preview on an .xlsx, a .docx and a .pptx, grown and on a phone; the Artifact Canvas opened from the file window.

## What did it fix? (PR #12462)
- Renaming in the head, then clicking another field: the focus went back to the name and what was typed next was lost. `finish()` in `pg_doc_head.js` gave the name the focus on blur too; now only Enter and Escape do.
- The file window's "You have unsaved changes." dialog drew an empty band between its title and its buttons: `pgConfirm()` printed an empty body. Now no body without a message or link.
- A channel's Preview grown to full screen kept "Full screen" as its button's name; now "Exit full screen".
- A full-screen Preview (grown, or any phone) stopped the sheet or page at 78vh over a black band; it now fills the window.
- In Quick Look, the arrow keys with the head's menu open stepped to the next file and threw the menu away; now the open menu keeps them.

## What read clean?
- No page error or console error in any state. No head wider than its window; a long name is cut with an ellipsis, whole in the tooltip.
- Save at 45 % until a change, "Unsaved changes" after a rename or a cell, Close asking; the phone's Back, ⋯ with Undo, Redo, the slot (Rotate Right works from it), Download; Escape closes an open menu first.
- A file without permission to edit opens in a new tab, as `explorer-file-window-head.md` says.

## What was left?
- A slot control pressed inside the phone's ⋯ menu leaves the menu open: the canvas's Import opens its own menu from there, so closing on any press would break it.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workflow/bug-hunt-areas-11.md, docs/memory/ui/document-head.md
