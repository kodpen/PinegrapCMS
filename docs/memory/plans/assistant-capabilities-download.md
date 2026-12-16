---
name: assistant-capabilities-download
description: Plan assistant-capabilities, step AC9 (owner 2026-12-16): a design the assistant makes in the talk on an Artifact Canvas, its card, and Download of a design, a video and a document
priority: 6
---

## What is it for?
- Owner (2026-12-16, agent channel message 2801): "asistana pdf, tasarım gibi şeyler isteyip indirebilirsek iyi olur. artifact canvastan tasarlar."
- Today an assistant draws a canvas only when asked in a channel (`draw_canvas`, `read_canvas`, `edit_canvas`: `workspace/agent-canvas-assistants.md`). AC4 and AC5 bring it into a canvas that is open. Nothing makes a design from the talk itself, and no card of the plan has "Download".

## How is a design made in the talk?
- The three canvas tools are offered in a request of a person's talk with an assistant too. The canvas is a line of the talk, its file in the talk's own folder, read by its person only (`workspace/assistant-talk-server.md`). Read and edit reach only canvases of that talk.
- The same operations and limits as in a channel (`workspace/agent-canvas-overview.md`); no second way to draw. A poster, a banner, a letterhead, a slide set, a report of several pages: each page a scene.
- The picture is pending until it is drawn: by the server where it can, else by the asker's open panel tab (AC6).

## What is the design's card?
- Under the answer, in the cards' look (`ui/assistant-panel-cards.md`): the picture of the first scene, the name, the board's size and "4 pages" with two scenes or more.
- Foot: "Open" (fill: the Artifact Canvas, where the Assistant tab of AC4 goes on with the same talk), "Download" (quiet, a menu), "Send to channel" (ghost, as AC7's).
- A later edit by the assistant redraws the same card; it makes no second one.

## What does "Download" give?
- A menu of what the canvas itself can save, each row offered as the canvas offers it:
- "Picture (PNG)": the first scene; with more scenes the row says so.
- "PDF": every scene a page, a canvas of one scene too. Its pages are pictures: the text in them cannot be selected, and the menu's hint says it.
- "Presentation (.pptx)" with two scenes or more; "Video (MP4)" while something moves, where a video can be drawn (AC6).
- The file is drawn by the person's own tab with the canvas's own code (`M.pdfFile()`, the slides, the frames: `ui/image-editor-present.md`, `image-editor-presentation-save.md`) and handed to the browser. Nothing is written on the site and nobody else is told.
- While it draws the row shows the pages or frames done; a failure is one sentence on the card.
- The cards of AC7 get it too: a video's card "Download" (the file as drawn), a document's card "Download as PDF", written by the server with dompdf (`core/dompdf-embedding.md`) from the document's text, so its text can be selected.

## What must not be skipped?
- Search first: where the canvas tools are offered and where the canvas saves a PDF, a .pptx and a video; the card calls those, it copies none.
- A download asks the talk's read gate again; a canvas of another person's talk is never reached by its id.
- No table, no column, no setting. A limit the tools do not have today is asked first.
- Tests, red first: the tools offered in a talk and refused for a canvas outside it; the menu's rows by scenes and motion; the document's PDF.
- Screen check: the card in the panel and the Workspace, light and dark, 1440 and 390 px; each download opened.
- `workspace/assistant-design-card.md` is written.
