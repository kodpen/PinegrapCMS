---
name: editor-save-keeps-window
description: Save in the Word, Excel and image editors (file window, a channel's Preview, Artifact Canvas) only saves: the window stays open, the unsaved mark clears, a notice says so (#12607)
---

## What does Save do in the office and image editors?
- Owner (2026-12-01, agent channel, poll 2, message 69): "Kaydet açık bıraksın". Save only saves: the window stays open, the unsaved mark clears and a short notice says it was saved.
- Closing is the window's own close button, which still asks while there are unsaved changes; in the File Manager's file window the question offers "Save and close" (`ui/explorer-file-window-head.md`), the one place a save closes. The file list behind is refreshed when the window closes, or at the save when that costs nothing.
- All three editors behave the same: a Word file, an Excel file and an image.

## How does each window do it?
- File Manager's file window (`saveFileEditor()` in `view_folders.php`): the toast, the list reloaded, then `keepFileEditorOpen()` takes the saved row (name, size, facts) and the head says "Saved" with the time. A workbook or a document is read again (`loadOfficePreview(…, again)`): the old view stays until the new one, on the same sheet (`options.sheet`, the view's `sheet()`) and scroll, so the next save is checked against the version just written.
- A failed read of a workbook or a document says "The request failed. Please try again." in the box instead of loading on, on the first open too.
- A channel's Preview (`previewFile(file, onSaved, again)` in `workspace.js`): a replace redraws the window on `result.message.file` the same way; Send of an edited copy closes it, the copy being another message.
- Artifact Canvas (`pg_image_editor.js`): `sent()` and the SVG save go through `saved()`; replace, copy and new call `keepOpen()`: `opening` is the saved document, `savedAt` gives "Saved", a line says it. New switches to replace on the new file. Close, the discard button and a closed dialog end with the last save (`savedResult`), so the caller's promise still hears it. An unchanged replace writes nothing and stays.
- A photo drawn on the file itself (base 0) asks `open` again after the save (`Editor.keptHooks`, versions part) and draws the next save on the version kept, else the edits would go in twice; without one the saved file opens afresh.
- Still closing: a canvas posted to a channel or a note (`url`), one handed back (`callback`). The page loader (`data-pg-image-edit`, `#pg-image-edit=`) reloads the page after Close, not after each save.
- While a save of a workbook or a document runs, its view is held (`view.hold(true)`): nothing is typed into a view about to be replaced. A field or text changed meanwhile in the file window stays and reads "Unsaved changes"; Save and close then keeps the window. Close pressed on a channel's preview during a save waits for the answer. Leaving the page with unsaved changes asks in both.

## What did it fix?
- #12607: Save wrote the file and closed the window; going on with the work meant finding the file and opening it again.
- `tests/editor_save_keeps_window_test.php`. On a sandbox (2026-12-01): a .docx, an .xlsx on its second sheet and a .jpg saved twice each, the window open on the new file, the scroll and sheet kept, the photo written once per save; Close asked only with a change.
