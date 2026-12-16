---
name: explorer-file-window-head
description: The File Manager file window (#file_edit_modal) under the shared document head since #12306: name renamed in place, state, Undo and Redo, slot, Save, more menu, Close asking
---

## What is the file window's head?
- Since #12306 the window has no dialog head and no foot: one document head (`document-head.md`, code in `document-head-part.md`) built by `drawFileEditHead()` in `view_folders.php`, for every kind of file the window opens. The page prints `pg_doc_head_includes()` beside the code editor's includes.
- Left to right: the kind's tile (`FILETYPE_ICONS`; Word blue, workbook teal, presentation amber, picture, video and PDF rose, sound violet, the rest gray: `fileEditTone()`), the name, the size (`size_label`), the state; Undo and Redo of a Word or Excel file; the slot; Save; ⋯; Close.
- The dialog's title "Edit File" stays as the dialog's label for screen readers (`visually-hidden`).

## Where did the Name field go?
- Into the head: the name is renamed in place (click, Enter or leaving keeps, Esc restores). It is not saved by itself: it fills the hidden `#file_edit_name` and goes with Save, as the field did. Folder, description and the design flag stay in the body.

## What does the slot hold, and the menu?
- Slot (`fileEditSlot()`): "Edit in Artifact Canvas" (a picture other than SVG, a video the canvas takes), Rotate Right (icon), a design file's editor (`explorer-file-window-design-file.md`). On a phone it moves into ⋯ with its listener.
- ⋯: "Open in new tab" and "Download" (the window's words of today), and for an SVG the own rows "Save a copy as PNG/JPG/WEBP" (`rasterizeSvg()`, one at a time). All run through `runFileTool()`.
- A .pptx keeps Present and Edit in Artifact Canvas on its slides' row in the body (`platform/office-pptx-present.md`).

## How do Save and the state work?
- Save is the head's main button, filled, at 45 % strength until something changed (`gate`); Ctrl+S in the code editor or an Office file still saves.
- `refreshFileEditState()` compares the window's snapshot with the one taken when the folder list came in (`fileEditDirty()`): "Unsaved changes" while they differ, nothing otherwise. It runs on input and change in the window, the code editor's `onChange`, the Office view's `onChange` and a rename.
- While saving: "Saving…" and Save disabled. A refusal: "Could not save", the reason as tooltip, the error line in the body as before, until the next change. Success keeps the window open since #12607 (`ui/editor-save-keeps-window.md`): the toast, "Saved" with the time, the list behind reloaded.

## What does Close do with unsaved changes?
- Asks the close question (`#file_close_modal`, `requestCloseFileEditor()`, #12793): "Your changes to {name} are not saved." with "Save and close" (the one filled button, focused), "Close without saving" and "Cancel". The same for a text file, a document and a workbook.
- Save and close saves as Save does (`saveFileEditor(closed)`) and closes only once the save answered; a refused save keeps the window and says why in it ("Could not save", the error line). While a save is on its way Close asks nothing.
- Before #12793: `pgConfirm`, two buttons. Escape and a click beside the file window still do nothing; Escape on the question is Cancel (`ui/explorer-row-tips-redraw.md`).

## How do Undo and Redo reach the head?
- The window passes `history(canUndo, canRedo)` to `pgOfficeView.render()`. A workbook or a document read for editing then draws no pair on its bar, calls `history` whenever the pair would be drawn, and offers `view.undo()` / `view.redo()`. The first call redraws the head with Undo and Redo. The keys (Ctrl+Z, Ctrl+Y, Ctrl+Shift+Z) are unchanged.
- A channel's Preview passes `history` too since #12338 (`view-windows-head.md`). A text file has the code editor's own keys and no pair.

## How is it tested?
- `tests/explorer_file_window_head_test.php`: the markup (no dialog head or foot, the hidden name), the head's options in the source, the Office view's option. Not run in a browser here.
