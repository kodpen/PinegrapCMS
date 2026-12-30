---
name: image-editor-open-again
description: The Artifact Canvas when the picture's own request fails at opening: asked for again once by itself, then the message with "Try again" beside Close; what stays closed for good
module: image_editor
---

## What happens when the picture does not arrive?
- `loadImage()` (`assets/js/pg_image_editor.js`) asks for it a second time by itself after a short pause; the stage goes on saying "Opening the image…".
- When that fails too, `fail(message, again)` puts "The image could not be opened." and "Try again" on the stage. Close (Back on a phone) works as before; the other controls are off until a press of "Try again", which gives back only those `fail()` had switched off.
- Every later request has an address of its own (`retry=<number>` after the file's stamp), so a kept failure is not the answer. An address of another site is asked for as it is: a signed one refuses an added word.
- Only the newest request draws: a picture that arrives late, or after the editor was closed, is dropped.

## Where is there no "Try again"?
- The server's refusal (file not found, no right to it) and an SVG that cannot be read: the message and Close alone, as asking again gives the same answer.
- A version's picture (a `blob:` address) and a `data:` address: the bytes are already here.

- The request that names the file (action `open`) lost on the way: the message and Close, as before.

## Why?
- Symptom: an article's cover opened by its file name said "The image could not be opened" though the server had found the file; one lost request on a slow site locked the editor and only Close was left (#23715).
- Tried on a sandbox (2026-12-30): `image_editor_edit.php?file_name=` opens names with spaces, letters outside ASCII, `+`, `%`, `#`, `&` and `'`, files in private and membership folders (as an administrator), a 54 MP JPEG, WebP and SVG. The address is not the cause.

Related: docs/memory/ui/image-editor-modal.md, docs/memory/ui/request-fails-second-half-hunt.md
