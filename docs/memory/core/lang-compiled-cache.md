---
name: lang-compiled-cache
description: The compiled language cache data/temp/lang_<code>.php (opcache) and, without OPcache, the word index lang_<code>.idx: speed, the signature that rebuilds them, atomic write, the gate
---

## What is the compiled cache?
- Since PR #1933 `pg_lang_map()` keeps each language as a PHP array in `data/temp/lang_<code>.php` (`pg_lang_cache_path()`; a code that is not a plain name builds no path). opcache holds the array in shared memory, so a request reads the language without decoding JSON: PHP 8.3 CLI, Turkish (29,686 keys), median of 20: 27 ms decoding the shards, 0.2 ms from opcache's memory, 5.7 ms from opcache's file cache.
- Only where OPcache runs (`pg_lang_cache_useful()`): without it PHP compiles the 10 MB file in every request, as slow as the JSON and 20 MB more at its peak (PR #19640). It asks the ini values, not `opcache_get_status()`, which hosts restrict.
- The file holds `signature` and `map`. The signature (`pg_lang_cache_signature()`) is a hash of every source file's name, mtime and size, so a shard added, removed or written with an older time (an update copying the package's times) rebuilds it; "newer than" alone would miss the last case.
- Written by `pg_lang_cache_write()` through a temporary file and `rename()` (`pg_lang_write_file()`), then `opcache_invalidate()` (a server may not check file times). A file that does not parse is rebuilt. `data/temp` missing, or the write failing: the JSON is decoded each request as before (24-40 ms, +10 MB); nothing fails.

## And without OPcache?
- `lang()` reads each word from the language's index, `data/temp/lang_<code>.idx` (`pg_lang_index_open()`, `pg_lang_index_word()`, PR #20025): the map would be 19.5 MB of every request. Measured: 0.15 ms to open, 3 µs a word, against 71 ms to decode the JSON; the first request after a change writes the file in 0.2 s with 6 MB, one shard at a time.
- The same signature as the compiled cache rebuilds it, and the file's own size stands in its first line, so one cut short is written again. Written beside and renamed: two requests at once each write their own, a request already reading keeps the old file.
- No index: OPcache on, a language in one file (English), `data/temp` that takes no file. `lang()` then reads `pg_lang_map()` as before. Other readers of a whole language still take the map; one word is `pg_lang_wording()`.

## Why no is_writable() check, and what when rename() fails?
- Only `is_dir()` is asked; the write answers. On the Windows dev site `is_writable()` of `data/temp` (read-only attribute set by OneDrive) said no, so the cache was never written and every request decoded the 28 shards (issue #6069, platform/windows-folder-is-writable.md).
- Windows does not rename over an existing file (above all one another request reads): `pg_lang_write_file()` then deletes the target and renames again; a request in between finds no cache and decodes the shards.
- Test: `tests/lang_files_test.php` writes through a stream wrapper whose folder stat is mode 0555. The wrapper has `stream_flush()`: since PHP 8.6 `file_put_contents()` answers false when the flush fails, and a wrapper without the method fails every flush (issue #13036). A test wrapper that opens streams needs it.
- The file starts with the Pinegrap header and the `PG_FUNCTIONS_DIR` gate, so it cannot run as a page (`data/temp/.htaccess` also denies it). Safe to delete; clearing `data/temp` only costs one rebuild.
- A caller naming its own `$local` folder gets the cache only with its own `$temp` (the tests do); with OPcache on the command line the tests' default `pg_lang_map('tr')` writes `pinegrap/data/temp/lang_tr.php` in the checkout, which git ignores.

Related: docs/memory/core/lang-files.md
