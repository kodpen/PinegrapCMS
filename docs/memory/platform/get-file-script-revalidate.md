---
name: get-file-script-revalidate
description: get_file.php answers a .css or .js file at its bare address no-cache (pg_file_cache_lifetime()), so a file saved in Edit JS or Edit CSS reaches browsers and CDNs at once (#14861)
---

## What does a .css or .js file get?
- At its bare address (`/site.js`, a style's `{path}site.js`): `Cache-Control: public, no-cache` (or `private, no-cache` by its folder). The browser and a CDN keep it but ask each time; `get_file.php` answers 304 while the file's `Last-Modified` (its mtime) is the same.
- At a stamped address (`?v=` as the designer and `pg_file_stamped_address()` print it, `?_t=` on the designer canvas): a week (`max-age=604800`), as every other file. An empty or non-string stamp counts as none.
- The rule is `pg_file_cache_lifetime($extension, $_GET)` in `includes/http_range.php` (pure; `get_file.php` requires it before the header, the 304 path included).

## Why?
- Edit JS, Edit CSS and Upload save the file again under the same name. With a week's `max-age` the browser never asked again, so visitors ran the old script for up to a week and a CDN kept it too; Edit CSS's `reload_theme.php` only helps the editing designer (#14861).
- A style's HTML holds the address as written, so no stamp can be added where it is printed; asking again costs a 304 per page view for each such file.

Tests: `tests/get_file_script_cache_test.php`. Related: panel-picture-change-stamp.md, cache-control-shared-caches.md
