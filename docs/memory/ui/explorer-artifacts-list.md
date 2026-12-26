---
name: explorer-artifacts-list
description: The File Manager's Artifacts view and its badge: the one file that says which files are artifacts, of what kind and how many, and who must read it (AV3 too)
---

## Who says which file is an artifact, and of what kind?
- One small file, loaded with `require_once` by whoever asks: the list's condition, the chips' counts and the pure function that gives the kind from the file's format. The screen and the API read the same one.
- A file is an artifact while its newest version carries `artifact = 1`, never `<> 0` ([[image-editor-artifact-mark]]).

Related: docs/memory/ui/image-editor-artifact-mark.md, docs/memory/ui/explorer-grid-tiles.md
