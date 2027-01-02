---
name: page-cache-litespeed
description: LiteSpeed's own cache (LSCache) is told not to store any PHP answer: the X-LiteSpeed-Cache-Control header, who sends it, what was stored before an update (#24262)
---

## What is the rule?
- Every PHP answer under LiteSpeed also tells the server's own cache not to store it: `X-LiteSpeed-Cache-Control: no-cache` (`waf_send_server_cache_header()` in `waf.php`, called by `waf_send_security_headers()` whatever the security headers' switch says).
- The file cache (`page-file-cache.md`) does the work there: a hit in 3 ms on OpenLiteSpeed. Never send `public` in the header.
- Files the server sends itself (stylesheets, scripts, panel pictures) keep their week and their 304.

## Which LiteSpeed?
- OpenLiteSpeed 1.9.6: tried (pages, pictures, 304, redirect, 404, ranges, short links, the API, every script at the root).
- LiteSpeed Enterprise: read in its documentation, not tried: "LiteSpeed Web Server will ignore the value of the Cache-control header and use only the value set by X-Litespeed-Cache-Control".

## Who sends it?
- Whatever loads `init.php` or runs under `router.php`, pictures and files included. A new entry point that loads neither calls `waf_send_server_cache_header()` itself, as the installer and `test_secure_mode.php` do.

## What about answers stored before the update?
- OpenLiteSpeed drops them by itself: a stored answer goes at the next request once the script behind it has another time, size or inode, and the update replaces `router.php`, which every visitor page runs through. A change of `init.php` or `.htaccess` alone drops nothing. Tried on 1.9.6, updated by Software Updater and by hand, with the cache storing everything and with cookies left out (confirmed 1, 2027-01-02).
- LiteSpeed Enterprise was not tried: there an administrator empties the server's cache once after updating.
- System Status > Server caches > Clear empties it at once (`pg_purge_caches()` sends `X-LiteSpeed-Purge: *`; tried on OpenLiteSpeed).

Related: docs/memory/platform/page-cache-proxy-rules.md, docs/memory/platform/page-cache-gate.md
