---
name: note-media-missing
description: A note picture whose file does not load becomes a "This file is not available." card, drawn in the browser on the error event; Edit the picture hidden, text unchanged
---

## What does a note's picture show when its file does not load?
- A `.ws-media-image` (`ws_note_media_html()`) whose `<img>` fires `error` becomes the file card's look without a link: a picture icon, the file's name and "This file is not available." in the size's place (`.ws-media-file.ws-media-missing`); the figure gets `ws-media-gone`.
- The name is the link's words (`data-ws-media-name`, else the picture's `alt`), else the address's last part, decoded (`mediaMissing()` in `workspace.js`).
- Symptom fixed (plan create-screens-first-use, NM1): My Notes showed an empty frame with the writing box's two buttons for a picture whose file went to the Recycle Bin.

## How is it decided?
- In the browser only: one `error` listener on `document`, caught on the way down (errors do not bubble), next to the media click listener in `workspace.js`. No request is added and the server's drawing is unchanged.
- The note's stored text keeps the link; nothing is written. Once the file is restored, the next drawing of the note shows the picture again.
- The picture viewer's list skips such a card: it is no longer an `a[data-ws-media="image"]`.

## What does the writing box do with it?
- The card's view is the server's drawing (`previewBlock()`), so the same listener replaces it there. `.ws-rich-block-media:has(.ws-media-gone) [data-ws-media-action]` hides Edit the picture (`backend.src.css`); Remove stays. There the card has no border of its own: the writing box's card is its frame.

## Where does it not apply?
- A file parked in the bin under `pgbin_<id>_…` has no `files` row under its name, so the server already leaves the line a link (`note-media.md`); the card covers every picture the server drew whose file the browser then cannot load (a sandbox check, 2026-12-01: a file of the row renamed away answered 404 and showed the card; put back, the picture).
- The print page (`workspace_notes_export.php?print=1`) and the shared note page do not load `workspace.js`. A channel message's attached picture is drawn by another path and is not changed here.

## How is it tested?
- `tests/workspace_note_media_missing_test.php`: `mediaMissing()` under Node (words, decoded address, bad encoding, query cut, empty), the listener's place and that it writes no text and sends no request, the CSS rule, the string in `ws_js_strings()`.
