---
name: lighter-load-hunt
description: Bug hunt of 2026-12-28, every door opened with the lighter load: constants, classes, named callables and guards whose file is not there, how the list was made, what was read clean
---

## What did the hunt of the doors opened with the lighter load look for?
- A path that uses a function, constant or class whose file the entry point no longer loads: a fatal error, or a `function_exists()`, `defined()` or `class_exists()` guard that answers "no" and leaves something out without a word.

Related: docs/memory/core/load-by-entry-point-hunt.md, docs/memory/platform/request-memory-ceilings.md, docs/memory/core/function-file-every-path.md
