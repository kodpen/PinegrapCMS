---
name: agent-canvas-save-layers
description: A canvas an agent saves into Files as a PNG keeps its document: it opens with its layers and its words enter the site's translation; other picture formats are flat, the answer's layers_kept says which
---

## What stays editable when an agent saves a canvas into Files?
- A PNG (`POST /workspace/messages/{id}/canvas/save`, format png, also when left out) keeps the canvas's document as the new file's first version, as a person's "Save to Files as a picture" does (`ui/image-editor-send.md`): it opens in the Artifact Canvas with its layers and scenes, and its text layers enter the site's translation (`core/picture-text-overview.md`).
- A .pptx keeps its document too. JPEG, WebP and AVIF are flat copies: no layers, no words to translate.
- The canvas in the channel is unchanged, and its own words still do not enter the translation.

- Built in `ws_canvas_save_write()` (#18795), so `workspace.changes.propose` and the assistants' saves keep the layers too. Before it a PNG was flat, so a page in another language showed its words untranslated.
- The marks of the agent's version (`picture`, `by`) are left out of the kept document (`ws_canvas_save_doc()`).

## How does the agent learn it?
- The answer's `layers_kept` (`ws_canvas_save_layers_kept()`, read back from the saved file's newest version, not from what the keep answered): true when the saved file opens with its layers, false for a flat copy, null while a tier 1 save waits on its card.

Related: docs/memory/workspace/agent-canvas-save.md, docs/memory/ui/image-editor-send.md
