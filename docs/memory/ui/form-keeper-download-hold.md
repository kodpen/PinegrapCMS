---
name: form-keeper-download-hold
description: A panel button whose answer is a file (Backup Manager's Download, exports, PDFs) is free again once the file has begun (#21334): how the page knows, and what a second press says before that
---

## When is a download button free again?
- Once its file has begun. Before, the form keeper held the same button for 30 s, as for a save: the page of a download is never left, so a second press did nothing and nothing was said (#21334).

Related: docs/memory/ui/form-keeper.md, docs/memory/ui/button-busy-state.md, docs/memory/ui/loading-curtain.md
