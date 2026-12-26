---
name: picture-files-load
description: How the files of the image editor and the picture work (editing, drawing, a picture's words) are loaded since functions.php no longer names them: the loader, who calls it, what it saved
---

## Who loads the picture files?
- Not `functions.php`. Whatever edits a picture, draws one or reads its words loads them before the first line that names one of their functions or constants.
- A file that is not in the general load is required where it is used; nobody asks whether its function is there.

Related: docs/memory/core/functions-manifest-load.md, docs/memory/core/office-files-load.md, docs/memory/platform/request-memory-limit.md
