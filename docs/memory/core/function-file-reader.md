---
name: function-file-reader
description: How the test reads that a function's file is loaded on every path that calls it, in and outside includes/fn: what each entry point has for certain and which loaders it follows
---

## What does the reader of the loads cover?
- Every module of `includes/fn/` and every file outside it that declares functions (ERP, Workspace, API, drivers, root files) is loaded on each path that calls it, and `tests/functions_manifest_load_test.php` reads that strictly.
- It is told what each entry point has for certain; a shape it cannot follow gets a `require_once` at the call, never a line in an exception list.

Related: docs/memory/core/function-file-every-path.md, docs/memory/core/functions-manifest-load.md
