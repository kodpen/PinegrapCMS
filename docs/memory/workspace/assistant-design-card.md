---
name: assistant-design-card
description: A design the assistant draws in a talk (AC9): the canvas tools in a talk, its hidden line, the design's card, Download of a design, a video and a document
---

## How is a design made in a talk?
- Owner (2026-12-16): a PDF, a design and the like are asked of the assistant and downloaded; it designs on the Artifact Canvas.
- Pinegrap AI's `draw_canvas`, `read_canvas` and `edit_canvas` (`agent-canvas-assistants.md`) run in a talk's request as in a channel: `ws_canvas_ai_offered()` holds for a talk, whose writer is its one person (`ws_talk_answer_writer()`). No second way to draw; the same operations and limits.
- The canvas is a line of the talk under the request, its file in the talk's own folder. Read and edit reach only a canvas of the request's own channel (`ws_canvas_ai_target()`), so never another person's talk.
- `includes/workspace/assistant_talk_design.php`. After a draw, `ws_talk_design_kept()` names it in the request's work file as `designs` (file_id, message_id; the newest 4, `WS_TALK_DESIGNS`). A picture the server did not draw is left to the person's open panel tab (`ws_talk_piece_picture()`, `assistant-background-pieces.md`), after an edit too (`ws_talk_design_pending()`).
- The canvas's own line is left out of the talk's view (`ws_talk_design_line()` in `ws_talk_line_left_out()`: not mine, an app's, a reply with a file); its card stands under the answer.
- Claude draws, reads and edits it with `POST /workspace/claude/requests/{id}/canvas` (`assistant-claude-canvas-routes.md`).

## What is the card?
- `ws_talk_design_cards()` (one files query, the newest version of each) gives each answer `designs`; `design()` in `pg_assistant_cards.js` draws them first among the results, in the panel, the Workspace and the Artifact Canvas's tab.
- The first scene's picture (its address carries `?v=<version>`, so an edit shows), the name, "1920 × 1080 · 4 pages" with two scenes or more, "Drawing the picture…" while pending.
- Foot: "Open" (filled, `view_folders.php?file=N&canvas=1`), "Download" (quiet, a menu), "Send to channel" (ghost, `?send=1`). A later edit draws the same card again; it makes no second one.

## What does Download give?
- Rows from `ws_talk_design_rows()`: "Picture (PNG)" (hint "The first scene only." with scenes), "PDF" (hint "Each page is a picture: its text cannot be selected."), "Presentation (.pptx)" with two scenes or more, "Video (MP4)" while something moves (`ws_talk_design_moves()`: a layer's in, loop, out or keys in any scene, the board's move, two scenes).
- The tab draws the file (`pgAssistantPieces.download()`): action `assistant_talk_download` kind `open` gives the document and the editor's configuration; `PgImageEditor.parts.makeDownload()` paints it with the save's own code.
- The parts used: PNG by `renderFrame()`, PDF by `pdfJob()` (a canvas of one scene is one page), slides by `drawSlides()`, video by `animJob()` (MP4, WebM where the browser makes no MP4). Kind `pptx` sends the slides; the server writes the .pptx with `pg_pptx_write_slides()` and answers it in base64. The browser saves it; nothing is written on the site.
- While it draws, the card's status line says "Drawing the file · 3 / 4"; a failure is "The file could not be made.".
- A video's card: "Download" (quiet, the file as drawn). A document's card: "Download as PDF" (quiet): kind `document` (the answer's message id and the document's place), written by dompdf from its note markup (`ws_talk_document_pdf()`, A4, DejaVu Sans), so its text can be selected.

## Who may download?
- `ws_talk_design_reach()`: the file's message is in a talk the person reads (`ws_can_read_channel()`); a document's answer the same. A canvas of another person's talk is never reached by its id. No table, column or setting.

## Tests?
- `tests/assistant_design_card_test.php`: the tools in a talk and the target's channel check, the hidden line, the rows by scenes and motion, the card, the document's PDF, the gate, the script. Sandbox (#15939): all six files of two designs and the document's PDF opened.
