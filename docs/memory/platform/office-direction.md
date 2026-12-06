---
name: office-direction
description: Where Office files stand in the product (owner 2026-11-28): the own types (note, table, canvas) are the centre, Office files the way in and out; in-place editing is not grown further
---

## What is the direction?
- Owner (2026-11-28, `workflow/decisions-made-product-120.md`): documents, tables and presentations are the product's own types. A document is a Note, a table a Data table, a canvas the Artifact Canvas, a presentation a canvas with scenes.
- Office files are the way in and out: a file is opened, corrected and converted. The product never says it replaces Office.

## What does it mean for a proposal?
- New abilities go to the own types (they carry agents, the API and MCP, share links and channel cards), then to a conversion: Word to Note, Note to Word, canvas to .pptx, beside the ones there are (xlsx to a table, a table to xlsx, .pptx to canvas scenes, a canvas to PDF).
- Editing a Word or Excel file in place stays as built (`office-files-scope.md`). Its last plan has landed (the document's format, link, table and picture: `office-docx-overview.md`; simple formulas, `office-sheet-formulas.md`); nothing more is added there. This line is the architect's reading, told to the owner (agent channel message 15455).
- A .pptx gets no viewer or editor of its own: its preview draws the slides with the canvas's painter (`office-pptx-slides-preview.md`), "Present" and "Edit in Artifact Canvas" stand beside it (`office-pptx-present.md`), and it is edited as a canvas. Editing a .pptx in place and the binary .ppt are left out.
- The windows of the family share one head (`ui/document-head.md`).

## What is the family called?
- Owner (2026-11-28, `workflow/decisions-made-product-121.md`): Pinegrap Artifacts. An umbrella name: the types keep their own names on the screens.
- A file written for the family from that day on carries the owner's licence, not MIT (`core/artifacts-family-licence.md`).

## What is still open?
- Before the launch (owner 2026-12-04, `workflow/decisions-made-workspace-56.md`): a Note saved as a Word file (landed: My notes' and the channel card's "Download as Word", "Send as Word" from the note window and the card, `workspace/channel-note-send-as-word.md`), and in a channel's writing box the Insert menu's "Table" and "Document" open the own types, the paperclip holding files only (landed: `workspace/channel-table-window.md`, `workspace/workspace-channel-composer.md`).
- After the launch (aimed at 1 January 2027), each by a plan of its own: a Word file opened as a Note, a canvas saved as a .pptx, and one "New" menu (Document, Table, Canvas, Presentation) under the family's name.
- What the preview's drawing does not count yet (master and layout text styles, a theme font replaced without being named): `office-pptx-slides-preview.md`.
