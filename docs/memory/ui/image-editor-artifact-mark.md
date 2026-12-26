---
name: image-editor-artifact-mark
description: file_versions.artifact, the mark of a version made in the Artifact Canvas: which document counts, who sets it, how the rows there before got theirs
module: image_editor
---

## Which version is marked as made in the Artifact Canvas?
- `file_versions.artifact` is 1 for a save whose document is a canvas of its own, a presentation, an animation or a video, or a photo with at least one layer (`workflow/decisions-made-schema-106.md`).
- It stays 0 for a photo with only crop, turns, adjustments, a filter or a frame, for a redacted save and for a row without a document.
- A file is an artifact while its newest version carries the mark.

Related: docs/memory/ui/image-editor-versions.md, docs/memory/workflow/decisions-made-schema-106.md
