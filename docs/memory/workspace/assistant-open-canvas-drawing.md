---
name: assistant-open-canvas-drawing
description: A drawing asked from an open Artifact Canvas goes to that canvas; a file of its own only when asked for one, and the answer says when nothing went to the canvas (#21779)
---

## Where does a drawing asked from an open canvas go?
- To that canvas, with `change_canvas` (Pinegrap AI, a model assistant) or `canvas-steps` (an assistant connected over the API). A file of its own beside it is drawn only when the person asks for one.
