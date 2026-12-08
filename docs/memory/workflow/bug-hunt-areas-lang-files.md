---
name: bug-hunt-areas-lang-files
description: Bug hunt of the language file shards and their compiled cache (2026-12-08): shard of a key, exact text, three-way merge, shard checks, data/temp/lang_<code>.php; read clean, nothing fixed, no issue
---

## What was the area?
- `includes/fn/lang_files.php` with its callers: `pg_lang_map()`, `pg_lang_source()`, `pg_lang_read_folder()`, the cache read and write in `includes/fn/lang.php`, and `tools/tr_add.php`, `tools/tr_resolve.php`, `tools/check_lang.php`. `tests/lang_files_test.php` passed (17 tests) and `check_lang.php` passed before the hunt.

## What was tried, and why did it read clean?
- Shard of a key: an upper-case letter goes to its lower-case shard, a digit to `0`, an empty key, a space, a NUL byte or a non-ASCII first letter to `_`. `pg_lang_split()`, `pg_lang_shard_problems()` and `tr_add.php` all use the same `pg_lang_shard_of()`.
- Exact text: number-like keys (`"10"`, `"9"`, `"-1"`) come back from `json_decode()` as integers and are written back as the same strings, in `strcmp` order, still an object. Quotes, backslashes, newlines, `/` and U+2028 write and read back byte for byte. An empty map is `{}` plus a newline.
- Three-way merge: a key added on both sides takes the branch's value. A key changed on one side and removed on the other keeps the changed value, whichever side changed it. A key removed on one side and left alone on the other is removed. A shard's own edits stay when a single file's edits are moved onto it. Values are compared after decoding, so escaping in the text never counts as an edit.
- Shard checks: a list (`[...]`), `null`, a byte order mark, text before `{`, a key written twice, a missing or extra final newline, a value that is not a string and a key in the wrong shard are all reported.
- Cache out of date after an update: the signature holds each file's name, time and size and is taken before the files are read. A shard written while it is being read gives a cache whose signature no longer matches, so the next request builds it again. A shard added or removed, or a move from a single file to a folder, changes the names.
- Two requests writing the cache at once: each writes a temporary file and renames it. If the older one lands last, its signature does not match and the cache is built again. A file cut short does not parse; the `ParseError` is caught and the cache is built again. Nothing ever serves the wrong text.
- A write that fails: the map read from the JSON is still returned and the next request tries again (`core/lang-compiled-cache.md`).

## What was seen and left, and why?
- On a threaded server (Apache's module on Windows), the temporary file is named `.tmp-<pid>`, so two threads rebuilding at the same moment share it. The worst outcome is one more JSON decode, or a cache file that does not parse and gets rebuilt. No user sees wrong text, so it was not changed.
- With `opcache.validate_timestamps=0` and `opcache_invalidate()` blocked by `opcache.restrict_api`, a rebuilt cache is never picked up. Each request then decodes the JSON and writes the file again. That is a speed problem on a rare setting, not wrong text. Fixing it means a file name per signature, which is a design change outside a hunt.
- `glob()` reads `[` in the install path as a pattern, so a site whose path contains brackets finds no shards and speaks English. The same holds for every `glob()` in the code, so it is not part of this area.
- A value that is a nested object or array instead of a string: `check_lang.php` reports it, and `tr_add.php --normalize` would write it as `Array`. The value is already broken in the file, and `lang()` cannot use it either.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/core/lang-files.md, docs/memory/core/lang-compiled-cache.md, docs/memory/core/lang-file-writes.md
