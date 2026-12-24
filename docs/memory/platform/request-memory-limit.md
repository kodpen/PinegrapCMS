---
name: request-memory-limit
description: What an ordinary request takes under the default memory_limit of 128 MB without OPcache, which files are read only when used, the test that warns early
---

## Why did panel requests end with "Allowed memory size of 134217728 bytes exhausted"?
- Without OPcache every PHP file a request includes stays in its memory as compiled code until the request ends, and the reader's language file is a map of its own on top. `functions.php` read every module of `includes/fn/` whatever was asked.
- Symptom: a panel in a translated language, `memory_limit = 128M`, no OPcache: an `api.php` answer or `settings_pane.php?search=1` is empty with status 500, the PHP error log names `includes/fn/lang.php` or `includes/workspace/bootstrap.php`.

Related: docs/memory/platform/install-memory-limit.md, docs/memory/core/functions-php-split-rules.md, docs/memory/core/lang-compiled-cache.md
