---
name: view-windows-head
description: Quick Look (drawQuickLookHead()) and a channel's Preview (drawPreviewHead()) under the document head since #12338: what each holds, Save and Undo there, Close asking
---

## Which view windows draw the document head?
- Since #12338: Quick Look in `view_folders.php` (`drawQuickLookHead()`, called by `renderQuickLook()` for each item) and a channel's Preview in `assets/js/workspace.js` (`drawPreviewHead()`, from `previewFile()`). Both build `pgDocHead.build()` (rule `document-head.md`, code `document-head-part.md`).

## What does Quick Look's head hold?
- In `.ql-bar#quicklook_head`: the tile (`quickLookKind()`: a file the file window's icon and tone, a page blue, a product or group teal, an ERP document rose), the name, the meta of today (`quickLookMeta()`); no state (view only).
- Download (an editable file, an ERP document with a download address); the edit door, quiet: "Edit" opens the one file window (`openFileEditor()`), a product's or group's screen, an ERP document's screen (`erpGotoLabel()`).
- ⋯: "Open in new tab", "Copy address" (a file or a page), and under 1024 px "Details" (`openDetailsSheet()`), which was the bar's info button. Close gets the id `quicklook_close`, which focus goes to (`focusQuickLookClose()`); under 640 px, where Close is hidden, the head's Back takes it (#12485).
- No grow: Quick Look already fills the screen. A visually hidden `#quicklook_name` still names the overlay. Escape with the head's menu open closes the menu only; the arrows do not step to another file while it is open (#12462).

## What does a channel's Preview hold?
- The dialog has no dialog head: `.ws-preview-head` holds the head. Tile by the file's name (`previewKind()`: Word blue, workbook teal, presentation amber, PDF and video rose), the name, the size (`sizeLabel(file.size)`), the state.
- Slot: "Save as data" of a sheet (`previewTableButton()`); its form still opens in the dialog's footer, which holds nothing else.
- Grow says "Exit full screen" while the window fills the screen (`pg_doc_head_words()`); a full-screen Preview (grown, or under 1,024 px) has its sheet, document or page fill the window under the head, with no black band (#12462).
- Download (icon), Save of a workbook or document read for editing ("Save" or "Send the edited copy", dim until a change, the old foot's help line as its tooltip), ⋯ with "Open in new tab", grow (`dialog-fullscreen` on and off), Close.
- Undo and Redo: the window passes `history` to `pgOfficeView.render()`, so the bar draws no pair and the head is drawn again with them.
- State: "Unsaved changes" while cells or paragraphs changed, "Saving…", "Could not save" with the reason (the error toast stays). A save closes the window with the toast as before.
- Close, Escape or a press outside with changes ask through `ask()` (`file_cells_unsaved` / `file_paragraphs_unsaved`, "Close"), no longer `window.confirm`.
- A record's screen does not print `pg_doc_head_includes()`: there the Preview draws a plain head with the name and Close.

## What is left?
- The Office view's sheet tabs and a presentation's "Present" stay inside the view's body; the head's rule puts them in the slot. Moving them needs `pg_office_view.js` to hand them over.
- Tests: `tests/view_windows_head_test.php`. Not run in a browser.
