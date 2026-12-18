---
name: image-editor-paste
description: Ctrl+V on the Artifact Canvas (#12721): pasted files through importFile() in order, a same-site item's address taken (CD2), refusals said, text fields kept
module: image_editor
---

## What does Ctrl+V paste?
- `onPaste()` (`pg_image_editor_layers.js`) takes the clipboard's files (`clipboardData.files`, else its file items) and hands each, in order, to `importFile()` as a drop does (`image-editor-import.md`): a picture or screenshot as a picture layer, an SVG through the sanitizer, an MP4, M4V or WebM (a screen recording copied in the file explorer) as a video layer with Import's checks, upload in parts and refusals (`image-editor-clip.md`), a sound file as a sound.
- The choice is pure: `M.pasteChoice(files, copied)` gives `files` (each with `M.importKind()`, '' for a refused one), else `layers` (the layers copied with Ctrl+C come back), else nothing.
- With nothing to paste, a clipboard holding only an item's address goes as a dropped address does (`dropAddress()`, CD2 #16247, `image-editor-drop-address.md`): one of this site becomes a layer by its kind; one of another site is not fetched and gets "This item is on another site: …".
- Added in #12721; before it a paste took pictures only.

## What is never pasted on the canvas?
- A paste into a text field (INPUT, TEXTAREA, SELECT) or an edited text (`isContentEditable`) stays the field's; with a box open (`confirmBox`), while saving or in the Languages view nothing is pasted.
- A clipboard holding other text (a file's path from a screen recorder, text with an address inside) fetches nothing and adds nothing.

## What says why a paste failed?
- The editor's notice (`showMessage()`): a refused type ("{name} cannot be imported: Import takes pictures, SVG drawings, MP4 or WebM videos and sounds."), a picture the browser cannot open, a video it cannot decode (`X.video.message()`), and a callback save (Workspace) with no Files for a video or a sound (`clipNeedsFiles`, `soundNeedsFiles`).
- The Select tool's hint ends "Drop a picture, a video or a sound here, or paste it with Ctrl+V, to add it as a layer." (CD3); the status line cuts a long hint with an ellipsis (hidden on a phone), so the hint is also its `title`.

## Where are the tests?
- `tests/image_editor_paste_test.php`: the kinds, the choice and its order, the handler going through `importFile()`, the hint's words. The address: `tests/image_editor_drop_address_test.php`.
