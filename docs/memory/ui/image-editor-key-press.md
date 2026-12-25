---
name: image-editor-key-press
description: Artifact Canvas Animate: which layer a press takes while the playhead stands between keys: M.hitLayer() with the moment's values, the clipping masks where they stand then
module: image_editor
---

## Which layer does a press take between two keys?
- The one drawn there at that moment, clipping masks included: a press on a part a mask hides goes to the layer seen there. `keyHit()` asks the hit test Select uses at rest (`M.hitLayer()`) with the moment's values, not a geometry of its own.
