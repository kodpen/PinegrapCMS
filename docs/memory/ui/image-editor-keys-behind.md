---
name: image-editor-keys-behind
description: The Artifact Canvas open over a screen: its keys never reach the listing or the design behind it, where the focus goes when Undo or Redo switches off, which fields keep Ctrl+Z
module: image_editor
---

## Who takes a key while the Artifact Canvas is open over a screen?
- The canvas, or nobody. A screen's own key handler asks `document.querySelector('dialog[open]')`, never `.dialog[open]` alone: the canvas is `<dialog class="pgie-dialog">`, without Bootstrap's class.
