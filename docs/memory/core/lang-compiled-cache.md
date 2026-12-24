---
name: lang-compiled-cache
description: The compiled language cache data/temp/lang_<code>.php that pg_lang_map() reads through opcache: speed, the signature that rebuilds it, atomic write, no writable data/temp, the gate (PR #1933)
---

## What is the compiled cache?
- Since PR #1933 `pg_lang_map()` keeps each language as a PHP array in `data/temp/lang_<code>.php` (`pg_lang_cache_path()`; a code that is not a plain name builds no path). opcache holds the array in shared memory, so a request reads the language without decoding JSON: PHP 8.3 CLI, Turkish (29,686 keys), median of 20: 27 ms decoding the shards, 0.2 ms from opcache's memory, 5.7 ms from opcache's file cache.
- Only where OPcache runs (`pg_lang_cache_useful()`): without it PHP compiles the 10 MB file in every request, as slow as the JSON and some 20 MB more memory at its peak, which left the Turkish installer 7 MB of the default 128 on PHP 7.1 (PR #19640). There no cache is read or written. A site's front page without OPcache: 702 → 706 ms, 114 → 100 MB; with OPcache nothing changes. It asks the ini values, not `opcache_get_status()`, which hosts restrict.
- The file holds `signature` and `map`. The signature (`pg_lang_cache_signature()`) is a hash of every source file's name, mtime and size, so a shard added, removed or written with an older time (an update copying the package's times) rebuilds it; "newer than" alone would miss the last case.
- Written by `pg_lang_cache_write()` through a temporary file and `rename()` (`pg_lang_write_file()`), then `opcache_invalidate()` (a server may not check file times). A file that does not parse is rebuilt. `data/temp` missing, or the write failing: the JSON is decoded each request as before (24-40 ms, +10 MB); nothing fails.

## Why no is_writable() check, and what when rename() fails?
- Only `is_dir()` is asked; the write answers. On the Windows dev site `is_writable()` of `data/temp` (read-only attribute set by OneDrive) said no, so the cache was never written and every request decoded the 28 shards (issue #6069, platform/windows-folder-is-writable.md).
- Windows does not rename over an existing file (above all one another request reads): `pg_lang_write_file()` then deletes the target and renames again; a request in between finds no cache and decodes the shards.
- Test: `tests/lang_files_test.php` writes through a stream wrapper whose folder stat is mode 0555. The wrapper has `stream_flush()`: since PHP 8.6 `file_put_contents()` answers false when the flush fails, and a wrapper without the method fails every flush (issue #13036). A test wrapper that opens streams needs it.
- The file starts with the Pinegrap header and the `PG_FUNCTIONS_DIR` gate, so it cannot run as a page (`data/temp/.htaccess` also denies it). Safe to delete; clearing `data/temp` only costs one rebuild.
- A caller naming its own `$local` folder gets the cache only with its own `$temp` (the tests do); with OPcache on the command line the tests' default `pg_lang_map('tr')` writes `pinegrap/data/temp/lang_tr.php` in the checkout, which git ignores.

Related: docs/memory/core/lang-files.md
