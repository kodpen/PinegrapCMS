---
name: function-file-every-path
description: A function's file is loaded on every path that calls it: where the load stands, what a load in a branch does to the other branch, and what the test reads
---

## Where does the load of a function's file stand?
- `require_once` stands unconditionally in the function that calls, before the call: a load inside an `if` or a loop leaves the other path with an undefined function, an error page.
- The list of the modules `functions.php` does not load and the test that reads their callers: `functions-manifest-load.md`.

Related: docs/memory/core/functions-manifest-load.md
