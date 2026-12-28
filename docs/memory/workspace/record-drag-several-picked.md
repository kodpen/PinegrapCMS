---
name: record-drag-several-picked
description: Several picked rows, files or messages dragged together put all their record tags in the writing box, at most 10 at a time (LIMIT in workspace_ref_drag.js), one notice for the rest (#22640)
module: assistant_panel
---

## What arrives when one of several picked records is dragged onto a writing box?
- The tags of all the picked ones that carry a tag, in the order of the list. A row that is not among the picked goes in alone, and the picking stays as it was (`workflow/decisions-made-product-428.md`).

## How many at most?
- 10 records at a time: `LIMIT` in `assets/js/workspace_ref_drag.js`, the only place of the figure (the notice reads it from there).
