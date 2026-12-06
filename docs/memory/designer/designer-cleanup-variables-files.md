---
name: designer-cleanup-variables-files
description: Clean up and the designs' variables files: never listed as unused files, never read as references for the Variables list (PR #13126)
module: design_cleanup_list
---

## Is a variables file ever listed under Files?
- No design's: `pg_design_variables_file_is()` (`design-variables-<id>.css`) is skipped in `pg_cleanup_file_list()`, as each is found by its name only and no text names it. Before PR #13126 only the open design's was skipped, so Clean up listed every other design's and Remove sent it to the Recycle Bin, taking that design's variables away.
- A deleted design's file is skipped too: a design in the Recycle Bin may come back.

## Is a variables file read for references?
- No: `pg_cleanup_refs_add_files()` skips it. It declares every own variable of its design (`--pg-var-c-<key>: …`), so before PR #13126 every own variable counted as read and the Variables list stayed empty.

Related: docs/memory/designer/designer-cleanup-window.md
