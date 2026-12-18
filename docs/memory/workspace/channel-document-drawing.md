---
name: channel-document-drawing
description: Drawing in words of a document written in a channel as a note: board B1 Insert's "Document" and the note window's foot, B2 "Send as Word" and "Download as Word", B3 what the Word file holds
---

## What is it?
- The drawing the owner chose (2026-12-04, agent channel message 364, `workflow/decisions-made-workspace-56.md`), line by line. Built by plan `workspace-document-note`.

## Board B1: Insert's "Document"
1. The writing box's Insert menu gets the item "Document" right after "Table", with the note icon. It is offered where "Write a note" is offered today.
2. A click opens today's "Write a note" window unchanged: the title, the text with its toolbar.
3. The window's foot: "Cancel", then a split button (since #16232 it stands in the window's head and the foot is gone: `write-note-window.md`). Its main part reads "Save as a note" (today's "Send"); its arrow opens two lines, "Save as a note" (ticked) and "Send as Word".
4. "Save as a note" does what "Write a note" does today: the note is kept in the channel and its card is posted.
5. "Send as Word" posts the text as a .docx file message named after the title; no note is kept. The file opens in the preview window as any Word file.
6. The choice is not remembered: the window opens on "Save as a note" every time.
7. An empty title or text is refused under its field for both choices.

## Board B2: a note as a Word file
1. A note's card in a channel, its "⋯" menu: "Send as Word" after "Edit", for who may post. It posts the note's newest text as a .docx file message; the note stays.
2. The same menu and the note's own "⋯" menu on My notes: "Download as Word", beside "Download as Markdown" and "Print".
3. "Export all" keeps Markdown; it gets no Word choice.
4. While the file is made the menu line shows the look's busy state; a failure is a notice, the note is untouched.

## Board B3: what the Word file holds
1. The title as the document's title, then the text in the note's order.
2. Kept as Word's own parts: headings of level 1 to 3, paragraphs, bold, italic, strike, highlight, links, bullet and numbered lists with their levels, a checklist (its box as a ticked or empty box sign before the line), a quote, a code block in a fixed-width font, a divider, a table block with its head row.
3. A picture is put in when its file can be read and is 5 MB or under; else its name stands in its place.
4. A mention is written as its name, a link to a note or a task as its title with the link.
5. What Word has no part for (a formula cell, a live block) is written as the text the note shows.
6. No head or foot text, no page numbers; the default font and A4. The file opens in the product's own Word preview without a warning.

Related: docs/memory/workspace/channel-notes-written.md, docs/memory/workspace/workspace-notes-export.md
