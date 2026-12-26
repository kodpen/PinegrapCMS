---
name: functions-manifest-load
description: What functions.php must load and what a caller loads itself: the test that names a use of a module outside the manifest without a load before it, how a module is taken out
---

## How is a module taken out of the manifest of functions.php?
- Its line leaves `functions.php`, and every file that uses it gets a `require_once` before the first use, in the same block.
- `tests/functions_manifest_load_test.php` names the file, the line and the name of each use that has no load before it.

Related: docs/memory/core/functions-php-split-rules.md, docs/memory/platform/request-memory-limit.md
