---
name: picture-tiles-busy-state
description: Pictures card: which request dims a tile (aria-busy) and lifts it again; a quiet facts read after the Artifact Canvas never ends a running Rotate or Optimize (#17022)
---

## Which request sets and lifts a tile's busy state?
- `runFileAction()` (`assets/js/product_builder.js`): only a non-quiet action (Optimize, Scale down, Rotate) sets `aria-busy="true"`, and only that request removes it in `.always()`.
- The quiet `facts` read sent when the tab gets the focus back after Edit in Artifact Canvas never touches `aria-busy`.

## What does a busy tile refuse?
- Any second call of `runFileAction()`, quiet facts read included: the entry check returns while `aria-busy` is `true`.

## What did it fix?
- #17022: the quiet read's `.always()` removed `aria-busy` for every request, so coming back to the tab while a Rotate ran lifted the tile's dimming and offered a second Rotate (the server refused it as busy).

Related: docs/memory/ui/picture-tiles-file-actions.md
